<?php

declare(strict_types=1);

/**
 * Hersteller, Kennung, Firmware und Seriennummer eines Z-Wave-Geräts. Reines PHP.
 *
 * Z-Wave-Geräte nennen nur Nummern. Die Zuordnung folgt der öffentlichen Herstellerliste (zwave-js, Z-Wave Alliance,
 * abgeglichen am 26.12.2026), mit dem Namen, der auf dem Gerät steht. Modellnamen gibt es bewusst nicht,
 * die Liste wäre groß und schnell veraltet.
 */
class ADOK_ZWave
{
    public const MODULE_GUID = '{101352E1-88C7-4F16-998B-E20D50779AF6}';

    private const VENDORS = [
        '0002' => 'Danfoss', '0005' => 'Intermatic', '001D' => 'Leviton', '0039' => 'Honeywell', '003B' => 'Allegion', '0047' => 'Somfy',
        '0059' => 'Secure Meters', '0060' => 'Everspring', '0063' => 'Jasco', '007A' => 'Merten', '0081' => 'Siegenia', '0084' => 'FortrezZ',
        '0085' => 'Fakro', '0086' => 'Aeotec', '008A' => 'BeNext', '00A5' => 'NodOn', '00A6' => 'Swiid', '00B0' => 'Telldus', '0108' => 'D-Link',
        '0109' => 'Vision Security', '010E' => 'Danalock (Poly-Control)', '010F' => 'Fibaro', '0115' => 'Z-Wave.Me', '0118' => 'TKB Home',
        '0129' => 'Assa Abloy', '0131' => 'Zipato', '0135' => 'Zyxel', '0138' => 'BRK', '013C' => 'Philio', '0142' => 'Rademacher',
        '0148' => 'Eurotronic', '0149' => 'Widom', '014A' => 'Ecolink', '0154' => 'Popp', '0159' => 'Qubino', '015C' => 'Bosch',
        '015F' => 'MCO Home', '0165' => 'NodOn', '0175' => 'devolo', '0176' => 'Telldus', '019A' => 'Sensative', '019B' => 'Heatit',
        '01B6' => 'Namron', '0208' => 'Hank', '0234' => 'Logic Group', '0239' => 'Stelpro', '0258' => 'Shenzhen Neo', '025C' => 'Hauppauge',
        '0260' => 'Heiman', '026E' => 'Springs', '0271' => 'Steinel', '027A' => 'Zooz', '0313' => 'Hoppe', '031E' => 'Inovelli',
        '0330' => 'Sunricher', '0344' => 'Heltun', '0346' => 'Ring', '0371' => 'Aeotec', '0403' => 'Abus', '0409' => 'Abus', '0438' => 'Namron',
        '0460' => 'Shelly', '5254' => 'Remotec',
    ];

    /** Angaben aus ZW_GetInformation(). Bei unbekanntem Hersteller steht seine Nummer mit in der Kennung. */
    public static function product(array $info): array
    {
        $hex = fn (string $key): string => is_string($info[$key] ?? null) && preg_match('/^[0-9a-f]{4}$/i', $info[$key]) ? strtoupper($info[$key]) : '';
        $maker = $hex('ManufacturerID');
        if (in_array($maker, ['', '0000', 'FFFF'], true)) {
            return []; // noch nicht abgefragt
        }
        $vendor = self::VENDORS[$maker] ?? '';
        $code = array_filter([$vendor === '' ? $maker : '', $hex('ProductType'), $hex('ProductID')], 'strlen');
        $firmware = $info['VersionApplication'] ?? '';
        $serial = $info['SerialNumber'] ?? '';
        return array_filter([
            'vendor'   => $vendor,
            'model'    => implode(':', $code),
            'firmware' => is_string($firmware) && preg_match('/^\d+\.\d+$/', $firmware) && (float) $firmware > 0 ? $firmware : '',
            'serial'   => is_string($serial) && preg_match('/^(?!0+$)[\w\-]{5,40}$/', $serial) ? $serial : '',
        ], 'strlen');
    }
}
