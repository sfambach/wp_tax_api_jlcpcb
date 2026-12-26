<?php declare(strict_types=1);

namespace TaxApiJlcpcb\Core\Order;

use TaxApiJlcpcb\Core\Reorder\BoardSpecs;

/**
 * The `pcbParam` of JLC's «Create an order» (and of the quote, which takes the same craft data) from a board revision: the six
 * values the revision keeps (layers, thickness, solder mask, finish, copper) and the size and quantity asked on the page; every
 * other required member gets JLC's own default of its quote form. What the revision does not say is named in `missing`, never
 * guessed (2.0 item 45, provisional).
 *
 * ```mermaid
 * flowchart LR
 *   R["Revision (BoardSpecs)"] --> P["pcbParam"]
 *   G["Größe + Stückzahl (Seite)"] --> P
 *   P --> Q["Preis holen"] & B["Bestellung vorbereiten"]
 * ```
 *
 * @see /mnt/project-files/jlcpcb-api/Create an order.pdf (PcbOrderCraftData)
 */
final class PcbParam
{
    /** Solder mask colours of JLC (pcbColor), by the words a revision may hold. */
    private const COLOURS = [
        0 => ['green', 'grün', 'gruen'],
        1 => ['red', 'rot'],
        2 => ['yellow', 'gelb'],
        3 => ['blue', 'blau'],
        4 => ['white', 'weiß', 'weiss'],
        5 => ['black', 'schwarz'],
        6 => ['purple', 'lila', 'violett'],
    ];

    /**
     * @return array{param: array<string, mixed>, missing: list<string>}
     */
    public static function from(BoardSpecs $specs, ?float $widthMm, ?float $lengthMm, int $quantity, ?SerialQr $serial = null): array
    {
        $missing   = $serial === null ? [] : $serial->problems();
        $thickness = self::number($specs->thicknessMm);
        $colour    = self::colour($specs->solderMaskColour);
        $finish    = self::finish($specs->surfaceFinish);
        $outer     = self::number($specs->outerCopperOz);
        $inner     = self::number($specs->innerCopperOz);

        foreach (['layer' => $specs->layers, 'width' => $widthMm, 'length' => $lengthMm, 'thickness' => $thickness, 'pcbColor' => $colour, 'surfaceFinish' => $finish] as $key => $value) {
            if ($value === null) {
                $missing[] = $key;
            }
        }

        if ($quantity < 1) {
            $missing[] = 'qty';
        }

        $layers = $specs->layers ?? 0;

        return ['param' => [
            'layer'                     => $layers,
            'width'                     => $widthMm ?? 0.0,
            'length'                    => $lengthMm ?? 0.0,
            'qty'                       => max(0, $quantity),
            'thickness'                 => $thickness ?? 0.0,
            'pcbColor'                  => $colour ?? 0,
            'surfaceFinish'             => $finish ?? 1,
            'copperWeight'              => self::plain($outer ?? 1.0),
            'insideCuprumThickness'     => $layers > 2 ? self::plain($inner ?? 0.5) : '',
            'goldFinger'                => 0,
            'materialDetails'           => 0,
            'panelFlag'                 => 0,
            'panelByJLCPCB_X'           => 0,
            'panelByJLCPCB_Y'           => 0,
            'differentDesign'           => 1,
            'flyingProbeTest'           => 2,
            'castellatedHoles'          => 0,
            'orderDetailsRemark'        => '',
            'cascadeStructure'          => 0,
            'impedanceFlag'             => 'no',
            'isAddCustomerCode'         => 'nocode',
            'plateType'                 => 1,
            'autoConfirmProductionFile' => false,
            // Q5 (Stefan 23.12.): a serial number only where JLCPCB prints it — «Add Serial number QR code» is markOnPcb 4 (B27).
            'markOnPcb'                 => $serial !== null ? 4 : 1,
            'viaCovering'               => 1,
            'needTechnics'              => 0,
            'edgeRounding'              => false,
            'serviceConfigVos'          => [],
        ] + ($finish === 2 ? ['goldThickness' => 1] : []) + ($serial !== null ? ['serialQrCodeConfigData' => $serial->param()] : []), 'missing' => $missing];
    }

    /** «1,6 mm», «1.6», «2 oz» → the number; null when there is none. */
    public static function number(?string $text): ?float
    {
        return $text !== null && preg_match('/\d+(?:[.,]\d+)?/', $text, $m) === 1 ? (float) str_replace(',', '.', $m[0]) : null; // G21: JLCPCB text
    }

    public static function colour(?string $word): ?int
    {
        $word = mb_strtolower(trim((string) $word));

        foreach (self::COLOURS as $code => $words) {
            foreach ($words as $w) {
                if ($word !== '' && str_contains($word, $w)) {
                    return $code;
                }
            }
        }

        return null;
    }

    /** surfaceFinish: 0 HASL with lead, 1 lead-free HASL, 2 ENIG, 3 OSP. */
    public static function finish(?string $word): ?int
    {
        $word = mb_strtolower(trim((string) $word));

        return match (true) {
            $word === ''                                                                                   => null,
            str_contains($word, 'enig'), str_contains($word, 'gold')                                       => 2,
            str_contains($word, 'osp')                                                                     => 3,
            str_contains($word, 'lead-free'), str_contains($word, 'lead free'), str_contains($word, 'bleifrei') => 1,
            str_contains($word, 'hasl'), str_contains($word, 'verzinnt')                                   => 0,
            default                                                                                        => null,
        };
    }

    private static function plain(float $number): string
    {
        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }
}
