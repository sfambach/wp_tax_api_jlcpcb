<?php declare(strict_types=1);

namespace TaxApiJlcpcb\Core\Order;

/**
 * A person's yes to exactly this order (2.0 item 45, Koordinator 23.12.: «wirklich bestellen nur durch Stefans eigenen Klick mit
 * Rückfrage»): made only by the WordPress page after the confirm step, for the payload it showed. A changed payload is another
 * order and needs another yes.
 */
final class OrderConsent
{
    private function __construct(public readonly string $fingerprint, public readonly int $user)
    {
    }

    /** @param array<string, mixed> $payload */
    public static function fingerprint(array $payload): string
    {
        return hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** @param array<string, mixed> $payload the very payload the person confirmed */
    public static function given(array $payload, int $user): self
    {
        if ($user <= 0) {
            throw new \InvalidArgumentException('An order needs the person who confirmed it.');
        }

        return new self(self::fingerprint($payload), $user);
    }

    /** @param array<string, mixed> $payload */
    public function covers(array $payload): bool
    {
        return hash_equals($this->fingerprint, self::fingerprint($payload));
    }
}
