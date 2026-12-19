<?php

declare(strict_types=1);

use VnrLabs\Beehive\PlatformContracts\AuditEntry;
use VnrLabs\Beehive\PlatformContracts\AuditEntryFactory;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;
use VnrLabs\Beehive\PlatformContracts\CorrelationId;
use VnrLabs\Beehive\PlatformContracts\FieldChange;
use VnrLabs\Beehive\PlatformContracts\FieldChangeCollection;
use VnrLabs\Beehive\PlatformContracts\FieldError;
use VnrLabs\Beehive\PlatformContracts\FieldValue;
use VnrLabs\Beehive\PlatformContracts\PackageIdentityResolver;
use VnrLabs\Beehive\PlatformContracts\PermissionCatalog;
use VnrLabs\Beehive\PlatformContracts\PermissionContributor;
use VnrLabs\Beehive\PlatformContracts\PermissionDefinition;
use VnrLabs\Beehive\PlatformContracts\PermissionDefinitionFactory;
use VnrLabs\Beehive\PlatformContracts\ProblemDetails;
use VnrLabs\Beehive\PlatformContracts\RequestContext;
use VnrLabs\Beehive\PlatformContracts\RequestId;

$check = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};

$correlation = new CorrelationId('corr-demo-42');
$makeContext = static fn (?RequestId $request) => new readonly class($request, $correlation) implements RequestContext
{
    public function __construct(private ?RequestId $request, private CorrelationId $correlation) {}

    public function requestId(): ?RequestId
    {
        return $this->request;
    }

    public function correlationId(): ?CorrelationId
    {
        return $this->correlation;
    }
};

$request = $makeContext(new RequestId('req-A1'));
$downstream = $makeContext(new RequestId('req-B1'));
$job = $makeContext(null);
$unscoped = new class implements RequestContext
{
    public function requestId(): ?RequestId
    {
        return null;
    }

    public function correlationId(): ?CorrelationId
    {
        return null;
    }
};
$check(
    $request->requestId()->value !== $downstream->requestId()->value
    && $request->correlationId() === $downstream->correlationId()
    && $job->requestId() === null && $job->correlationId() === $correlation
    && $unscoped->requestId() === null && $unscoped->correlationId() === null,
    'Request IDs must be local and correlation must survive in the job.',
);

$contributor = new class implements PermissionContributor
{
    public function permissions(): iterable
    {
        yield new PermissionDefinition('tasks.task.edit', 'tasks::permissions.edit', 'tasks');
    }
};

[$permission] = [...$contributor->permissions()];
$check($permission->abilityKey === 'tasks.task.edit', 'The contributor must expose its permission definition.');

$tasksProblem = new ProblemDetails(
    ProblemDetails::VALIDATION_FAILED, 422, 'Invalid input', 'platform::validation.failed', '/tasks',
    requestId: $request->requestId(), correlationId: $request->correlationId(),
    errors: ['title' => [new FieldError('too_long', 'Use at most 12 characters.', 'platform::validation.max', ['max' => 12])]],
);
$notesProblem = new ProblemDetails(
    ProblemDetails::VALIDATION_FAILED, 422, 'Saisie invalide', 'platform::validation.failed', '/notes',
    requestId: $downstream->requestId(), correlationId: $downstream->correlationId(),
    errors: ['title' => [new FieldError('too_long', '12 caractères maximum.', 'platform::validation.max', ['max' => 12])]],
);
$payloads = array_map(
    static fn (ProblemDetails $problem): object => json_decode(json_encode($problem, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR),
    [$tasksProblem, $notesProblem],
);

[$tasks, $notes] = $payloads;
$tasksError = $tasks->errors->title[0];
$notesError = $notes->errors->title[0];
$check(
    $tasks->type === $notes->type && $tasks->status === $notes->status
    && $tasks->code === $notes->code && $tasks->title_key === $notes->title_key
    && $tasks->correlation_id === $notes->correlation_id
    && $tasksError->code === $notesError->code && $tasksError->message_key === $notesError->message_key
    && (array) $tasksError->message_params === (array) $notesError->message_params,
    'Machine fields and translation keys must stay stable across domains and locales.',
);
$translate = static function (object $error, array $catalog): string {
    $template = $catalog[$error->message_key] ?? null;

    return $template === null ? $error->message : strtr($template, [':max' => (string) $error->message_params->max]);
};
$check(
    $translate($tasksError, ['platform::validation.max' => 'Max :max characters.']) === 'Max 12 characters.'
    && $translate($notesError, []) === '12 caractères maximum.',
    'A client must be able to translate or show readable fallback text.',
);

$change = new FieldChange('manager_id', FieldValue::absent(), FieldValue::present(null));
$time = new DateTimeImmutable('2026-12-09T10:00:00Z');
$update = new AuditEntry('task.updated', 'task', '42', $time, correlationId: $job->correlationId(), changes: new FieldChangeCollection([$change]));
$login = new AuditEntry('session.login', 'session', '7', $time);
$stream = new class implements AuditRecorder
{
    public array $entries = [];

    public function record(AuditEntry $entry): void
    {
        $this->entries[] = $entry;
    }
};
$counter = new class implements AuditRecorder
{
    public int $count = 0;

    public function record(AuditEntry $entry): void
    {
        $this->count++;
    }
};
$publish = static function (AuditRecorder $recorder) use ($update, $login): void {
    $recorder->record($update);
    $recorder->record($login);
};
$publish($stream);
$publish($counter);

$check($counter->count === 2 && $stream->entries === [$update, $login], 'Either recorder must accept both entries.');
$check(
    $stream->entries[0]->changes->jsonSerialize() === [[
        'field' => 'manager_id',
        'before' => ['present' => false],
        'after' => ['present' => true, 'value' => null],
        'masked' => false,
    ]] && $stream->entries[1]->changes === null,
    'The recorder must receive the distinction between absence, explicit null, and no changes.',
);

$failure = new RuntimeException('Audit recorder unavailable.');
$failing = new class($failure) implements AuditRecorder
{
    public function __construct(private RuntimeException $failure) {}

    public function record(AuditEntry $entry): void
    {
        throw $this->failure;
    }
};

$observedFailure = null;
try {
    $publish($failing);
} catch (RuntimeException $exception) {
    $observedFailure = $exception;
}
$check($observedFailure === $failure, 'A recording failure must reach the caller.');

$identity = PackageIdentityResolver::fromManifest(__DIR__.'/../composer.json');
$check($identity->shortName === 'platform-contracts', 'The resolver provides the Composer short name.');
$permissionFactory = new PermissionDefinitionFactory($identity);
$definition = $permissionFactory->auditRead();
$check($definition->abilityKey === 'platform-contracts.audit.read' && $definition->isAuditRead && $definition->packageName === $identity->fullName, 'The package factory attributes an explicit audit-read permission.');
$auditContributor = new class($definition) implements PermissionContributor
{
    public function __construct(private readonly PermissionDefinition $definition) {}

    public function permissions(): iterable
    {
        yield $this->definition;
    }
};
$catalogue = new PermissionCatalog([$contributor, $auditContributor]);
$check($catalogue->auditReadPermissions() === [$definition->abilityKey => $definition], 'The catalogue returns only explicit audit-read definitions.');
$publisher = new AuditEntryFactory($identity, recorder: static fn (): AuditRecorder => $counter);
$builder = $publisher->create('task.updated', 'task', '42');
$builder->record();
$check($builder->build()->packageName === 'vnrlabs/platform-contracts' && $counter->count === 3, 'The audit factory attributes and records its own package.');

return $payloads;
