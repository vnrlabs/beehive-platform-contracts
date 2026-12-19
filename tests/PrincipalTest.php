<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\ActorReference;
use VnrLabs\Beehive\PlatformContracts\PrincipalClaim;
use VnrLabs\Beehive\PlatformContracts\PrincipalContext;
use VnrLabs\Beehive\PlatformContracts\PrincipalUser;

final class PrincipalTest extends TestCase
{
    public function test_substitutable_context_preserves_verified_identity_and_ordered_claims(): void
    {
        $actor = new ActorReference('user', '007');
        $claims = [new PrincipalClaim('groups', 'a', 'oidc'), new PrincipalClaim('groups', 'b', 'oidc')];
        $external = new PrincipalUser($actor, 'oidc', 'issuer-a', '42', $claims);
        $claims[0] = new PrincipalClaim('groups', 'mutated', 'oidc');
        $local = new PrincipalUser(new ActorReference('user', '42'), 'session', 'local', '42', [new PrincipalClaim('verified', true, 'local')]);
        $enriched = $external->withEnrichment('hr', [new PrincipalClaim('hr.level', 3, 'hr')]);
        $read = static fn (PrincipalContext $context) => $context->principal();
        $context = static fn (?PrincipalUser $principal) => new readonly class($principal) implements PrincipalContext
        {
            public function __construct(private ?PrincipalUser $user) {}

            public function principal(): ?PrincipalUser
            {
                return $this->user;
            }
        };

        $this->assertNull($read($context(null)));
        $this->assertSame($actor, $read($context($enriched))->actor);
        $this->assertSame('oidc', $enriched->scheme);
        $this->assertSame(['a', 'b'], array_column($enriched->claims('groups'), 'value'));
        $this->assertSame('oidc', $enriched->claim('groups')->source);
        $this->assertSame(3, $enriched->claim('hr.level')->value);
        $this->assertSame('hr', $enriched->claim('hr.level')->source);
        $this->assertNull($external->claim('hr.level'));
        $this->assertSame([], $local->claims('groups'));
        $this->assertTrue($local->claim('verified')->value);
        $this->assertSame($external->subject, $local->subject);
        $this->assertNotSame($external->issuer, $local->issuer);
        $this->assertNotSame($external->actor, $local->actor);

        $this->expectException(InvalidArgumentException::class);
        $enriched->withEnrichment('hr', [new PrincipalClaim('hr.level', 4, 'hr')]);
    }

    public function test_nested_actor_is_readonly(): void
    {
        $principal = new PrincipalUser(new ActorReference('user', '1'), 'session', 'local', '1');

        $this->expectException(Error::class);
        $principal->actor->id = '2';
    }
}
