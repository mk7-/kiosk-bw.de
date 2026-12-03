<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Service;

/**
 * Raster-Karte Baden-Württemberg (Figma „Karte“, 39 × 44 Punkte, Abstand 16 px).
 * Ein Eintrag landet auf dem Rasterpunkt, der seinen Koordinaten am nächsten liegt –
 * Orte am Rand (Rhein, Bodensee) rücken auf den nächsten Landpunkt.
 * Feste Punkte (Felder „Kartenpunkt X/Y“) haben Vorrang.
 * Partial Map/Base.fluid.html zeichnet dieselbe Maske; bei neuer Karte beides neu erzeugen.
 */
final class MapGrid
{
    public const COLS = 39;
    public const ROWS = 44;

    // Landesgrenzen (WGS84) → Rasterrand
    private const MIN_LNG = 7.5121;
    private const MAX_LNG = 10.4955;
    private const MIN_LAT = 47.5324;
    private const MAX_LAT = 49.7876;

    /** Zeile für Zeile von Nord nach Süd, „1“ = Landpunkt */
    private const MASK = [
        '000000000000000000000001111100000000000',
        '000000000000000000000000111111000000000',
        '000000000000000000000001111111000000000',
        '000000000000101100000011111111100000000',
        '000000000000111100001111111111100100000',
        '000000000000111111011111111111111100000',
        '000000000000011110111111111111111100000',
        '000000000000011111111111111111111100000',
        '000000000000011111111111111111111100000',
        '000000000000111111111111111111111100000',
        '000000000000111111111111111111111100000',
        '000000000001111111111111111111111110000',
        '000000000001111111111111111111111110000',
        '000000000001111111111111111111111110000',
        '000000000011111111111111111111111111100',
        '000000000011111111111111111111111111100',
        '000000000111111111111111111111111111110',
        '000000001111111111111111111111111111110',
        '000000001111111111111111111111111111110',
        '000000011111111111111111111111111111110',
        '000000111111111111111111111111111111111',
        '000001111111111111111111111111111111101',
        '000011111111111111111111111111111111000',
        '000011111111111111111111111111111111000',
        '000011111111111111111111111111111111000',
        '000111111111111111111111111111111110000',
        '000111111111111111111111111111111000000',
        '000111111111111111111111111111110000000',
        '000111111111111111111111111111111000000',
        '001111111111111111111111111111111000000',
        '001111111111111111111111111111111000000',
        '011111111111111111111111111111111100000',
        '011111111111111111111111111111111100000',
        '011111111111111111111111111111111100000',
        '001111111111111111111111111111111100000',
        '001111111111111111111111111111111000000',
        '011111111111111111111111111111111100000',
        '011111111111111111111111111111111100000',
        '011111111111111111111111111111111100000',
        '111111111111100011111111111111111100000',
        '111111111111000010111111111111111100000',
        '011111111111111000000001111110000000000',
        '011101110011100000000000011000000000000',
        '001000000000000000000000000000000000000',
    ];

    public static function isLand(int $x, int $y): bool
    {
        return ($y >= 1 && $y <= self::ROWS && $x >= 1 && $x <= self::COLS) && self::MASK[$y - 1][$x - 1] === '1';
    }

    /**
     * Rasterpunkt [x, y] (1-basiert) oder null, wenn nichts verortet ist / weit außerhalb liegt.
     */
    public static function cell(?float $lat, ?float $lng, int $fixX = 0, int $fixY = 0): ?array
    {
        if ($fixX > 0 && $fixY > 0 && self::isLand($fixX, $fixY)) {
            return [$fixX, $fixY];
        }
        if ($lat === null || $lng === null) {
            return null;
        }
        $fx = ($lng - self::MIN_LNG) / (self::MAX_LNG - self::MIN_LNG) * (self::COLS - 1) + 1;
        $fy = (self::MAX_LAT - $lat) / (self::MAX_LAT - self::MIN_LAT) * (self::ROWS - 1) + 1;
        $best = null;
        $dist = 9.0; // höchstens 3 Punkte daneben, sonst nicht auf der Karte (z. B. Referenzfall außerhalb BW)
        foreach (self::MASK as $row => $line) {
            for ($col = 0; $col < self::COLS; $col++) {
                if ($line[$col] !== '1') {
                    continue;
                }
                $d = ($col + 1 - $fx) ** 2 + ($row + 1 - $fy) ** 2;
                if ($d < $dist) {
                    $dist = $d;
                    $best = [$col + 1, $row + 1];
                }
            }
        }
        return $best;
    }
}
