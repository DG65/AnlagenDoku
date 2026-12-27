<?php

declare(strict_types=1);

/**
 * Lizenz und Kosten der installierten Module: Angaben aus ADOK_LicenseCatalog, ergänzt um Preis und Bemerkung von Hand.
 */
class ADOK_Licenses
{
    /** Gewerbliche Nutzung laut Katalog, '' = Bibliothek nicht im Katalog */
    public const USES = [
        'core'  => 'included in Symcon',
        'free'  => 'free of charge',
        'terms' => 'free of charge, the module itself must not be sold',
        'ask'   => 'only with the consent of the author',
        'paid'  => 'subject to a charge',
        'none'  => 'not specified',
        ''      => 'unknown',
    ];
    private const NAMES = ['text' => 'Note in the documentation', 'purchase' => 'Purchased license', 'core' => 'Symcon license'];
    private const CORE = '{0945206A-47AA-4FDD-9093-99051E410E82}';
    /** Listenpreise der Kauflizenzen, Stand ADOK_LicenseCatalog::DATE */
    private const PRICES = [
        '{7F3CC70B-6215-48A8-B870-16683B98AA0B}' => 'IPSView Standard €79.90, Professional €119.90',
        '{CCC940E2-2EAB-6118-7D6B-39247C4AAF7E}' => 'IPSView Professional €119.90',
        'allardliao/simplelocaleforips'          => 'Light €199, Standard €299, Pro €379',
    ];

    /**
     * @param array $libraries Bibliotheken wie im Snapshot (id, name, author, version, url)
     * @param array $saved     Zeilen aus read()
     * @return array<int, array{id:string, name:string, version:string, author:string, mail:string, license:string, private:string, use:string, price:string, listPrice:string, note:string}>
     */
    public static function rows(array $libraries, array $saved): array
    {
        $own = array_column($saved, null, 'id');
        $out = [];
        foreach ($libraries as $l) {
            [$repo, $license, $use, $mail] = self::find($l['id'], $l['url'], $l['author']);
            $r = $own[strtoupper($l['id'])] ?? ['price' => '', 'note' => ''];
            $out[] = [
                'id' => $l['id'], 'name' => $l['name'], 'version' => $l['version'], 'author' => $l['author'], 'mail' => $mail,
                'license' => isset(self::NAMES[$license]) ? ADOK_Text::t(self::NAMES[$license]) : $license,
                'private' => ['terms' => 'free', 'ask' => 'free'][$use] ?? $use, 'use' => $use, 'price' => $r['price'], 'note' => $r['note'],
                'listPrice' => ADOK_Text::t(self::PRICES[strtoupper($l['id'])] ?? self::PRICES[strtolower($repo)] ?? ''),
            ];
        }
        return $out;
    }

    /** Preis und Bemerkung aus dem Formular */
    public static function read(string $json): array
    {
        $list = json_decode($json, true);
        $text = fn (array $r, string $field) => is_scalar($r[$field] ?? '') ? trim((string) ($r[$field] ?? '')) : '';
        return array_values(array_filter(
            array_map(fn ($r) => ['id' => strtoupper($text($r, 'Key')), 'price' => $text($r, 'Price'), 'note' => $text($r, 'Note')], array_filter(is_array($list) ? $list : [], 'is_array')),
            fn ($r) => $r['id'] !== ''
        ));
    }

    /**
     * Zuerst über die Kennung, dann über das Repo in der Adresse: Manche Autoren haben die Kennung gewechselt.
     *
     * @return array{0:string, 1:string, 2:string, 3:string} Repo, Lizenz, Nutzung, Kontakt
     */
    private static function find(string $id, string $url, string $author): array
    {
        if (strtoupper($id) === self::CORE) {
            return ['', 'core', 'core', 'support@symcon.de'];
        }
        $hit = ADOK_LicenseCatalog::LIBRARIES[strtoupper($id)] ?? null;
        if ($hit === null && preg_match('~github\.com/([\w.-]+/[\w.-]+)~i', $url, $m)) {
            $repo = strtolower((string) preg_replace('/\.git$/i', '', $m[1]));
            foreach (ADOK_LicenseCatalog::LIBRARIES as $l) {
                if (strtolower($l[0]) === $repo) {
                    $hit = $l;
                    break;
                }
            }
        }
        if ($hit !== null) {
            return $hit;
        }
        if (stripos($author, 'Symcon GmbH') === 0) {
            return ['', '', 'none', 'support@symcon.de'];
        }
        // Gilt laut seiner Webseite für alle seine Module
        return $author === 'Kai Schnittcher' ? ['', 'text', 'ask', 'kai@deinsmarthome.info'] : ['', '', '', ''];
    }
}
