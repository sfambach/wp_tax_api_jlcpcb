<?php declare(strict_types=1);

namespace TaxApiJlcpcb\Core\Reorder;

use TaxApiJlcpcb\Core\Order\PcbParam;

/**
 * Stefan 01.01.2027 («Lead Free wurde auch nicht übernommen»): a revision's values in the words of JLCPCB's quote form, to copy
 * over one by one — «LeadFree HASL», not «HASL bleifrei». An empty surface is lead-free HASL: he always orders lead-free.
 */
final class QuoteWords
{
    private const COLOURS  = [0 => 'Green', 1 => 'Red', 2 => 'Yellow', 3 => 'Blue', 4 => 'White', 5 => 'Black', 6 => 'Purple'];
    private const FINISHES = [0 => 'HASL(with lead)', 1 => 'LeadFree HASL', 2 => 'ENIG', 3 => 'OSP'];
    /** JLCPCB takes 5 boards at least. */
    public const MIN_QTY = 5;

    /**
     * @return list<array{key: string, value: string, preset: bool}> key: layers, thickness, colour, surface, outer, qty; preset: not
     *                                                               from the revision but the usual choice
     */
    public static function of(BoardSpecs $specs, float $quantity): array
    {
        $out       = [];
        $thickness = PcbParam::number($specs->thicknessMm);
        $colour    = PcbParam::colour($specs->solderMaskColour);
        $finish    = PcbParam::finish($specs->surfaceFinish);
        $outer     = PcbParam::number($specs->outerCopperOz);

        $specs->layers === null || $out[] = ['key' => 'layers', 'value' => (string) $specs->layers, 'preset' => false];
        $thickness === null || $out[] = ['key' => 'thickness', 'value' => self::plain($thickness), 'preset' => false];
        $colour === null || $out[] = ['key' => 'colour', 'value' => self::COLOURS[$colour], 'preset' => false];
        $out[] = ['key' => 'surface', 'value' => self::FINISHES[$finish ?? 1], 'preset' => $finish === null];
        $outer === null || $out[] = ['key' => 'outer', 'value' => self::plain($outer) . 'oz', 'preset' => false];
        $out[] = ['key' => 'qty', 'value' => (string) max(self::MIN_QTY, (int) ceil($quantity)), 'preset' => false];

        return $out;
    }

    private static function plain(float $number): string
    {
        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }
}
