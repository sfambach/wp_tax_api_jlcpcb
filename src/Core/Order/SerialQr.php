<?php declare(strict_types=1);

namespace TaxApiJlcpcb\Core\Order;

/**
 * B27 (Stefan 23.12.2026): JLCPCB prints a serial number on each board — «Add Serial number QR code» (markOnPcb 4) with its
 * `serialQrCodeConfigData` of «Create an order»: a prefix, an incrementing part and the code format. Off unless asked for on the
 * order (serial numbers stay off by default). The limits are JLC's own (errors 5005, 5006); a value past them is named, never cut.
 *
 * The serial of board n is the prefix followed by the incrementing part counted up by n − 1 with its width kept
 * («A-» + «001» → A-001, A-002 …). ⚠️ *INFERRED from JLC's form, the PDF does not spell out the counting.*
 *
 * @see /mnt/project-files/jlcpcb-api/Create an order.pdf (SerialQrCodeConfigData, errors 5005/5006)
 */
final class SerialQr
{
    public const QR = 1;
    public const DATA_MATRIX = 2;

    /** 5×5 mm code with plain text: up to 19 characters of prefix (JLC 5005); the 8×8 and 10×10 sizes take more, the smallest holds everywhere. */
    public const PREFIX_MAX = 19;

    /** Up to 6 characters of incrementing part with a printed code (JLC 5006). */
    public const INCREMENT_MAX = 6;

    public function __construct(
        public readonly string $prefix,
        public readonly string $increment,
        public readonly int $format = self::QR,
    ) {
    }

    /** @return list<string> what JLC would refuse, by the parameter's name */
    public function problems(): array
    {
        $out = [];

        if (mb_strlen($this->prefix) > self::PREFIX_MAX) {
            $out[] = 'prefixCode';
        }

        if ($this->increment === '' || mb_strlen($this->increment) > self::INCREMENT_MAX || preg_match('/^\d+$/', $this->increment) !== 1) {
            $out[] = 'incrCode';
        }

        if (! in_array($this->format, [self::QR, self::DATA_MATRIX], true)) {
            $out[] = 'qrCodeFormat';
        }

        return $out;
    }

    /** @return array<string, mixed> `serialQrCodeConfigData` as JLC takes it; position left to JLC (qrLocation 1, «no requirement») */
    public function param(): array
    {
        return [
            'qrCodeFormat'  => $this->format,
            'qrLocation'    => 1,
            'prefixCode'    => $this->prefix,
            'addUniqueCode' => false,
            'incrCode'      => $this->increment,
        ];
    }

    /**
     * The serial numbers the boards will carry, so the stock can take them per piece later (lot serial).
     *
     * @return list<string>
     */
    public function serials(int $quantity): array
    {
        if ($quantity < 1 || in_array('incrCode', $this->problems(), true)) {
            return [];
        }

        $width = strlen($this->increment);
        $start = (int) $this->increment;
        $out   = [];

        for ($n = 0; $n < $quantity; ++$n) {
            $out[] = $this->prefix . str_pad((string) ($start + $n), $width, '0', STR_PAD_LEFT);
        }

        return $out;
    }
}
