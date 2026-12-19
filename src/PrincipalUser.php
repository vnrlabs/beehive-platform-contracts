<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use InvalidArgumentException;

final readonly class PrincipalUser
{
    /** @var list<PrincipalClaim> */
    private array $attributes;

    /** @param iterable<PrincipalClaim> $claims */
    public function __construct(
        public ActorReference $actor,
        public string $scheme,
        public string $issuer,
        public string $subject,
        iterable $claims = [],
    ) {
        foreach ([$scheme, $issuer, $subject] as $identity) {
            if ($identity === '' || strlen($identity) > 4096) {
                throw new InvalidArgumentException('platform-contracts::exceptions.invalid_principal_identity');
            }
        }

        $attributes = [];
        foreach ($claims as $claim) {
            if (! $claim instanceof PrincipalClaim || count($attributes) >= 256) {
                throw new InvalidArgumentException('platform-contracts::exceptions.invalid_principal_claim');
            }

            $attributes[] = $claim;
        }
        $this->attributes = $attributes;
    }

    /** @return list<PrincipalClaim> */
    public function claims(string $name): array
    {
        return array_values(array_filter($this->attributes, static fn (PrincipalClaim $claim): bool => $claim->name === $name));
    }

    public function claim(string $name): ?PrincipalClaim
    {
        return $this->claims($name)[0] ?? null;
    }

    /** @param iterable<PrincipalClaim> $claims */
    public function withEnrichment(string $namespace, iterable $claims): self
    {
        if (! preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $namespace)) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_principal_enrichment');
        }

        $attributes = $this->attributes;
        foreach ($claims as $claim) {
            if (! $claim instanceof PrincipalClaim || ! str_starts_with($claim->name, $namespace.'.')
                || $claim->source !== $namespace || $this->claim($claim->name) !== null || count($attributes) >= 256) {
                throw new InvalidArgumentException('platform-contracts::exceptions.invalid_principal_enrichment');
            }

            $attributes[] = $claim;
        }

        return new self($this->actor, $this->scheme, $this->issuer, $this->subject, $attributes);
    }
}
