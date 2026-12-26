<?php

declare(strict_types=1);

/**
 * Geheimnis-Filter. Reines PHP, keine Symcon-Aufrufe.
 * Wird beim Einsammeln angewendet: Was hier maskiert wird, erreicht weder HTML noch Snapshot.
 */
class ADOK_SecretFilter
{
    public const MASK = '*** filtered ***';
    public const EMPTY = '(empty)';
    /** Eigener Text, damit der Leser den Schalter dazu findet */
    public const ADDRESS_MASK = '*** public address ***';

    private const SECRET_KEY = '/pass|pwd|kennwort|secret|token|credential|auth|bearer|cookie|session|psk|private|cert|signature|salt|hash|(api|access|shared|license|lizenz|app|client)[_\-]?key|key$|(installer|service|access|zugangs|unlock|security|sicherheits|grid[_\-]?guard)[_\-]?code|(^|[_\-])pin($|[_\-])|pin(code)?$|schl(ü|Ü|ue)ssel|(alarm|t(ü|ue)r|door|key)[_\-]?code|^codes?$|^(lizenz|licen[sc]e)$|hook[_\-]?(name|url|path|pfad|adresse)?$|(^|[_\-])(ir|rf|funk|raw)[_\-]?(code|data)s?$|(^|[_\-])pw($|[_\-])|pw$/i';
    private const IDENTITY_KEY = '/user|login|benutzer|account|e?mail|client[_\-]?id/i';
    /** Fahrgestellnummer, Kennzeichen, Standort: für eine Anlagendoku nie nötig, deshalb ohne Schalter */
    private const PRIVATE_KEY = '/(^|[_\-])(vin|fin)($|[_\-\d])|vin$|fahrgestell|kennzeichen|(^|licen[sc]e|number)[_\-]?plate$|latitude|longitude|breitengrad|l(ä|Ä|ae)ngengrad|coord|koordinat|geofence|(^|[_\-])(lat|lng|lon|long)($|[_\-])/iu';
    /** Zusammengesetzt wie „HomeLat“; Groß/Klein zählt, sonst träfe es auch „Salon“ */
    private const PRIVATE_KEY_CASE = '/[a-z\d](Vin|VIN|Lat|Lng|Lon|Long)$/';
    private const EMAIL = '/(?<![\w.%+\-])(?!git@)[A-Z0-9._%+\-]+@[A-Z0-9\-]+(?:\.[A-Z0-9\-]+)*\.[A-Z]{2,}(?![\w\-])/i';
    /** Fahrgestellnummern bekannter Hersteller. Der Herstellercode grenzt sie von 17-stelligen Seriennummern ab. */
    private const VIN = '/(?<![A-Z0-9])(?:5YJ|7SA|LRW|XP7|SFZ|WV[WG12]|WA[U1]|TRU|TMB|VSS|WB[ASYX0-9]|WM[WZEX]|4US|5UX|W1[KNV]|WD[BCDF]|WP[01]|W0[LV]|VXK|WF0|VF[0-9R]|VR[137]|ZF[AF]|ZAR|YV1|LYV|LPS|YSM|KM[H8]|TMA|KN[ABDE]|U5Y|NLH|JT[A-Z0-9]|SB1|NMT|VNK|JN[A-Z0-9]|SJN|JM[A-Z0-9]|JH[A-Z0-9]|LSJ|LGX|LC0|L6T|HES|UU1|SA[JL]|JF[A-Z0-9]|JS[A-Z0-9]|TSM)[A-HJ-NPR-Z0-9]{10}\d{4}(?![A-Z0-9])/';
    /** Koordinatenpaar mit mindestens drei Nachkommastellen (etwa 100 m genau) */
    private const COORDINATES = '/(?<![\d.])-?\d{1,2}\.\d{3,}\s*[,;\/ ]\s*-?\d{1,3}\.\d{3,}(?![\d.])/';

    /** Schlüssel, unter denen in Name/Wert-Paaren der Name steht, z. B. {"Name":"Password","Value":"..."} */
    private const PAIR_NAME = '/^(name|key|header|field|feld|parameter|param|ident|variable|property|caption|label|bezeichnung|schl(ü|ue)ssel)$/i';
    /** ... und der zugehörige Wert */
    private const PAIR_VALUE = '/^(value|val|wert|data|daten|content|inhalt|text|string|default)$/i';
    /** „name=wert“ und „Name: Wert“ in freiem Text, auch als JSON-Bruchstück mit (maskierten) Anführungszeichen */
    private const TEXT_SECRET = '/(?<![\w\-\/])([\w\-]*(?:passwor[dt]|passwd|passphrase|passcode|pass|pwd|pw|kennwort|secret|token|credentials?|authorization|authentication|auth|bearer|cookie|session|psk|signature|key|schl(?:ü|Ü|ue)ssel|pin(?:code)?|(?:installer|service|access|zugangs|unlock|security|sicherheits|alarm|t(?:ü|ue)r|door|key)[_\-]?code|(?<![\w\-])code)[\d_\-]*[\\\\"\']*\s*)(=|:(?!\/\/))(\s*)(\\\\*"[^"]*"|\\\\*\'[^\']*\'|[^\r\n]+)/iu';
    private const TEXT_OPTION = '/(?<!\S)(--?[\w\-]*(?:passwor[dt]|passwd|pass|pwd|pw|secret|token|key|pin)\s+)("[^"]*"|\'[^\']*\'|[^\s\-]\S*)/i';
    private const SECRET_QUERY = '/^(pass(word)?|pwd|token|access_token|key|apikey|api_key|secret|auth|sig|signature|session|sid)$/i';

    /** Felder, deren Wert als Ganzes ein Rechnername sein kann */
    private const HOST_KEY = '/(^|[_\-])(?i:host(name)?|server|domain|broker|gateway|endpoint|ip|(ip)?address|adresse|url|uri)$|[a-z\d](Host(name)?|Server|Domain|Broker|Gateway|Endpoint|Address|Adresse|URL|Url|URI|Uri|IP|Ip)$/';
    /** Adressen dieser Dienste zeigen auf einen privaten Anschluss, deshalb auch in freiem Text */
    private const DYNDNS = '/(?<![\w.\-])(?:[a-z0-9_\-]+\.)+(?:myfritz\.net|dyndns\.\w+|dynv6\.net|dynu\.\w+|ddns\.net|ddnss\.\w+|duckdns\.org|no-ip\.\w+|hopto\.org|zapto\.org|selfhost\.\w+|spdns\.\w+|goip\.de|feste-ip\.net|ipmagic\.de|synology\.me|myds\.me|quickconnect\.to|ts\.net)(?![\w\-]|\.\w)/i';
    /** Endungen, die nur im Heimnetz gelten */
    private const LOCAL_TLD = ['local', 'lan', 'home', 'internal', 'intern', 'intranet', 'localdomain', 'localhost', 'arpa', 'box', 'corp', 'private', 'test', 'invalid'];
    /** Quellen von Modulen, für jeden gleich: Sie verraten nichts über die Anlage */
    private const SOURCE_HOST = '/(^|\.)(github\.com|githubusercontent\.com|gitlab\.com|bitbucket\.org|codeberg\.org|symcon\.de)$/';
    /** Nach diesen Wörtern ist „1.2.3.4“ eine Versionsnummer */
    private const VERSION_WORD = '/(version|firmware|software|release|build|\bfw|\brev|\bv)/i';

    private bool $showUsernames;
    private bool $showPublicAddresses;
    /** @var string[] */
    private array $extra = [];
    /** @var array<string,int> */
    private array $log = [];

    /**
     * @param bool     $showUsernames Benutzernamen/Logins nicht maskieren
     * @param string[] $extraKeywords zusätzliche Schlüsselwörter (Teilstring, ohne Groß/Klein)
     * @param bool     $showPublicAddresses öffentliche IP-Adressen und Rechnernamen im Internet nicht maskieren
     */
    public function __construct(bool $showUsernames = false, array $extraKeywords = [], bool $showPublicAddresses = false)
    {
        $this->showPublicAddresses = $showPublicAddresses;
        $this->showUsernames = $showUsernames;
        foreach ($extraKeywords as $k) {
            $k = strtolower(trim((string) $k));
            if ($k !== '') {
                $this->extra[] = $k;
            }
        }
    }

    /** Ersatztexte in die Sprache des Dokuments bringen. */
    public static function translateMasks(string $text): string
    {
        return strtr($text, [self::MASK => ADOK_Text::t(self::MASK), self::ADDRESS_MASK => ADOK_Text::t(self::ADDRESS_MASK)]);
    }

    /** Namen aller PasswordTextBox-Felder eines Konfigurationsformulars (rekursiv, inkl. Listenspalten). */
    public static function passwordFieldsFromForm($form): array
    {
        $names = [];
        $walk = function ($node) use (&$walk, &$names) {
            if (!is_array($node)) {
                return;
            }
            $type = $node['type'] ?? null;
            if ($type === 'PasswordTextBox' && isset($node['name']) && is_string($node['name'])) {
                $names[$node['name']] = true;
            }
            // Listenspalte: {"name": "...", "edit": {"type": "PasswordTextBox"}}
            if (isset($node['edit']['type'], $node['name']) && $node['edit']['type'] === 'PasswordTextBox') {
                $names[(string) $node['name']] = true;
            }
            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        $walk($form);
        return array_keys($names);
    }

    /** Namen aller Eingabefelder eines Formulars (rekursiv, inkl. Listenspalten). @return string[] */
    public static function fieldNamesFromForm(array $form): array
    {
        $names = [];
        $walk = function (array $node) use (&$walk, &$names) {
            // Listenspalten haben „edit“, feste Spalten nur Name und Beschriftung: Die sagen nichts über den Feldtyp
            if (isset($node['name']) && is_string($node['name']) && (is_string($node['type'] ?? null) || isset($node['edit']['type']))) {
                $names[$node['name']] = true;
            }
            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        $walk($form);
        return array_map('strval', array_keys($names));
    }

    /**
     * Ob die Konfiguration Texte enthält, die nach Name und Wert harmlos aussehen und deren Feldtyp unbekannt ist.
     * Nur dann kann das Formular noch ein Passwortfeld verraten (Passwortfelder speichern immer Text).
     *
     * @param array<string,bool> $knownFields Feldnamen mit bekanntem Typ
     */
    public function needsForm(array $config, array $knownFields = []): bool
    {
        $log = $this->log;
        $need = $this->hasOpenText($config, $knownFields);
        $this->log = $log; // Probelauf, zählt nicht im Filterprotokoll
        return $need;
    }

    private function hasOpenText(array $arr, array $known): bool
    {
        foreach ($arr as $key => $value) {
            if (is_string($key) && $this->keyRule($key, []) !== null) {
                continue; // wird ohnehin maskiert
            }
            if (is_string($value)) {
                $trim = ltrim($value);
                $decoded = $trim !== '' && ($trim[0] === '[' || $trim[0] === '{') ? json_decode($value, true) : null;
                if (is_array($decoded)) {
                    $value = $decoded;
                }
            }
            if (is_array($value)) {
                // Ist das Feld selbst als Passwort bekannt, maskiert filterConfig() es ganz
                if ($this->hasOpenText($value, $known)) {
                    return true;
                }
                continue;
            }
            if (is_string($value) && $value !== '' && !(is_string($key) && isset($known[$key])) && $this->filterValue($value) !== self::MASK) {
                return true;
            }
        }
        return false;
    }

    /**
     * Filtert eine Konfiguration (Schlüssel => Wert).
     *
     * @param string[] $passwordFields Feldnamen aus dem Formular
     * @return array{0: array, 1: string[]} gefilterte Konfiguration, Liste maskierter Schlüssel
     */
    public function filterConfig(array $config, array $passwordFields = []): array
    {
        $masked = [];
        $pw = array_fill_keys(array_map('strval', $passwordFields), true);
        $out = $this->filterArray($config, $pw, '', $masked);
        return [$out, array_values(array_unique($masked))];
    }

    /**
     * Filtert einen einzelnen Wert so, als stünde er unter einem Feld namens $label
     * (z. B. Auslösewert eines Ereignisses unter dem Namen der Auslöser-Variable).
     *
     * @param mixed $value
     * @return mixed
     */
    public function filterLabeled(string $label, $value)
    {
        if (is_float($value) && !$this->isPrivateKey($label)) {
            return $value; // Messwert, kein Geheimnis
        }
        [$out] = $this->filterConfig([$label === '' ? 'Wert' : $label => $value]);
        $out = reset($out);
        return is_array($out) ? json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $out;
    }

    /** Objektnamen und Pfade: nur, was am Wert selbst sicher erkennbar ist. „Schlüssel: Haustür“ bleibt ein Name. */
    public function filterName(string $name): string
    {
        return $this->filterAddresses($this->filterPrivate($name));
    }

    /**
     * Öffentliche Adressen in einem gespeicherten Stand entfernen. Er kann aus einer Zeit stammen, in der sie sichtbar waren,
     * und würde sie sonst im Änderungsbericht zeigen.
     */
    public function hideAddresses(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = $this->hideAddresses($v);
            } elseif (is_string($v)) {
                $data[$k] = $this->filterAddresses($v, (string) $k);
            }
        }
        return $data;
    }

    /** Wertregeln auf freien Text (Objekt-Info, Aktionsparameter). JSON wird wie eine Konfiguration behandelt. */
    public function filterText(string $text): string
    {
        $trim = ltrim($text);
        if ($trim !== '' && ($trim[0] === '[' || $trim[0] === '{')) {
            $decoded = json_decode($text, true);
            if (is_array($decoded)) {
                [$out] = $this->filterConfig($decoded);
                return (string) json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        $res = $this->filterValue($text);
        return is_string($res) ? $res : self::MASK;
    }

    /** @return array<string,int> Anzahl Treffer je Regel */
    public function getLog(): array
    {
        ksort($this->log);
        return $this->log;
    }

    private function hit(string $rule): void
    {
        $this->log[$rule] = ($this->log[$rule] ?? 0) + 1;
    }

    private function filterArray(array $arr, array $pw, string $path, array &$masked): array
    {
        $out = [];
        $pair = $this->secretPair($arr, $pw);
        // In {"Name":"Host","Value":"…"} steht der Feldname im Wert daneben
        $hostPair = array_filter($arr, fn ($v, $k) => is_string($v) && is_string($k) && preg_match(self::PAIR_NAME, $k) && preg_match(self::HOST_KEY, $v), ARRAY_FILTER_USE_BOTH);
        foreach ($arr as $key => $value) {
            $k = (string) $key;
            $p = $path === '' ? $k : $path . '.' . $k;
            $rule = is_int($key) ? null : $this->keyRule($k, $pw);
            if ($pair !== null) {
                if ($k === $pair['nameKey'] && !isset($pw[$k])) {
                    $out[$key] = $value; // der Name selbst ist kein Geheimnis
                    continue;
                }
                if (in_array($k, $pair['valueKeys'], true)) {
                    $rule = $rule ?? $pair['rule'];
                }
            }

            if (is_bool($value) || $value === null) {
                $out[$key] = $value;
                continue;
            }
            if (is_array($value)) {
                if ($rule !== null) {
                    $out[$key] = self::MASK;
                    $masked[] = $p;
                    $this->hit($rule);
                } else {
                    $out[$key] = $this->filterArray($value, $pw, $p, $masked);
                }
                continue;
            }
            if ($rule !== null) {
                if ($value === '' || $value === 0 || $value === 0.0) {
                    $out[$key] = is_string($value) ? self::EMPTY : $value;
                } else {
                    $out[$key] = self::MASK;
                    $masked[] = $p;
                    $this->hit($rule);
                }
                continue;
            }
            if (is_string($value)) {
                // Verschachteltes JSON (Listen-Eigenschaften)
                $trim = ltrim($value);
                if ($trim !== '' && ($trim[0] === '[' || $trim[0] === '{')) {
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) {
                        $out[$key] = $this->filterArray($decoded, $pw, $p, $masked);
                        continue;
                    }
                }
                $filtered = $this->filterValue($value, $hostPair && preg_match(self::PAIR_VALUE, $k) ? 'Host' : $k);
                if ($filtered !== $value) {
                    $masked[] = $p;
                }
                $out[$key] = $filtered;
                continue;
            }
            $out[$key] = $value;
        }
        return $out;
    }

    /**
     * Name/Wert-Paar, dessen Name auf ein Geheimnis deutet.
     *
     * @return array{nameKey:string, valueKeys:string[], rule:string}|null
     */
    private function secretPair(array $arr, array $pw): ?array
    {
        $valueKeys = [];
        foreach (array_keys($arr) as $k) {
            if (is_string($k) && preg_match(self::PAIR_VALUE, $k)) {
                $valueKeys[] = $k;
            }
        }
        if (!$valueKeys) {
            return null;
        }
        foreach ($arr as $k => $v) {
            if (!is_string($k) || !is_string($v) || !preg_match(self::PAIR_NAME, $k)) {
                continue;
            }
            $rule = $this->keyRule(trim($v), $pw);
            if ($rule !== null) {
                return ['nameKey' => $k, 'valueKeys' => $valueKeys, 'rule' => $rule];
            }
        }
        return null;
    }

    private function keyRule(string $key, array $pw): ?string
    {
        if (isset($pw[$key])) {
            return 'Form (PasswordTextBox)';
        }
        if (preg_match(self::SECRET_KEY, $key)) {
            return 'Field name (secret)';
        }
        if ($this->isPrivateKey($key)) {
            return 'Field name (location/vehicle)';
        }
        if (!$this->showUsernames && preg_match(self::IDENTITY_KEY, $key)) {
            return 'Field name (user/login)';
        }
        $lk = strtolower($key);
        foreach ($this->extra as $e) {
            if (strpos($lk, $e) !== false) {
                return 'Custom pattern';
            }
        }
        return null;
    }

    private function isPrivateKey(string $key): bool
    {
        return preg_match(self::PRIVATE_KEY, $key) || preg_match(self::PRIVATE_KEY_CASE, $key);
    }

    /** Lizenzschlüssel, Fahrgestellnummern, Koordinaten, Funkcodes und E-Mail-Adressen, unabhängig vom Feldnamen. */
    private function filterPrivate(string $text): string
    {
        $rules = [
            'Value (license key)'    => '/\bNRG1\.[\w.\-]+/',
            'Value (vehicle number)' => self::VIN,
            'Value (coordinates)'    => self::COORDINATES,
            'Value (radio code)'     => '/(?<![0-9a-f])(?:26|b2|d7)00[0-9a-f]{20,}(?![0-9a-f])/i', // Broadlink: Infrarot, 433 und 315 MHz
        ];
        if (!$this->showUsernames) {
            $rules['Value (e-mail)'] = self::EMAIL;
        }
        foreach ($rules as $rule => $re) {
            $out = preg_replace($re, self::MASK, $text, -1, $n);
            if ($out === null) {
                $this->hit('Value (cannot be checked)');
                return self::MASK;
            }
            if ($n > 0) {
                $this->hit($rule);
            }
            $text = $out;
        }
        return $text;
    }

    /**
     * Öffentliche IP-Adressen und Rechnernamen im Internet. Adressen im Heimnetz bleiben, die braucht der Installateur.
     * Ein Rechnername zählt in Adressen (https://…), in Feldern wie „Host“ und bei DynDNS-Diensten auch in freiem Text.
     */
    private function filterAddresses(string $text, string $key = ''): string
    {
        if ($this->showPublicAddresses || strpbrk($text, '.:') === false) {
            return $text;
        }
        $hits = 0;
        $mask = function () use (&$hits): string {
            $hits++;
            return self::ADDRESS_MASK;
        };
        $steps = [
            fn ($t) => preg_replace_callback('~([a-z][a-z0-9+.\-]*://(?:\*\*\*@)?)(\[[0-9a-f:.]+\]|[^\s/:?#"\'<>\\\\,;)\]*]+)~i', fn ($m) => $m[1] . (self::isPublicHost($m[2]) ? $mask() : $m[2]), $t),
            fn ($t) => preg_replace_callback(self::DYNDNS, $mask, $t),
        ];
        if (preg_match(self::HOST_KEY, $key)) {
            $steps[] = fn ($t) => preg_replace_callback('~^(\s*)((?:[\w\-]+\.)+[a-z][a-z0-9\-]+)(?=\.?(?::\d+)?(?:/|\s*$))~i', fn ($m) => $m[1] . (self::isPublicHost($m[2]) ? $mask() : $m[2]), $t);
        }
        if (!preg_match(self::VERSION_WORD, $key)) {
            $steps[] = fn ($t) => preg_replace_callback('/(version|firmware|software|release|build|\bfw|\brev|\bv)?([\s:=.]{0,3})(?<![\w.])(\d{1,3}(?:\.\d{1,3}){3})(?!\.?\d|[a-z_])/i', fn ($m) => $m[1] === '' && self::isPublicIp($m[3]) ? $m[2] . $mask() : $m[0], $t);
        }
        $steps[] = fn ($t) => preg_replace_callback('/(?<![\w:.])[23][0-9a-f]{3}(?::[0-9a-f]{0,4}){2,7}(?![\w:])/i', fn ($m) => filter_var($m[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? $mask() : $m[0], $t);
        foreach ($steps as $step) {
            $out = $step($text);
            if ($out === null) {
                $this->hit('Value (cannot be checked)');
                return self::MASK;
            }
            $text = $out;
        }
        if ($hits > 0) {
            $this->hit('Value (public address)');
        }
        return $text;
    }

    private static function isPublicHost(string $host): bool
    {
        $host = rtrim(trim($host, '[]'), '.');
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::isPublicIp($host);
        }
        $labels = explode('.', strtolower($host));
        if (preg_match(self::SOURCE_HOST, strtolower($host))) {
            return false;
        }
        $tld = end($labels);
        return count($labels) > 1 && preg_match('/^([a-z]{2,}|xn--[a-z0-9\-]+)$/', $tld) === 1 && !in_array($tld, self::LOCAL_TLD, true);
    }

    private static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            return preg_match('/^[23][0-9a-f]{3}:/i', $ip) === 1;
        }
        $n = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? array_map('intval', explode('.', $ip)) : null;
        // Heimnetz, eigener Rechner, Provider-NAT und VPN (100.64/10), Multicast (KNX) und Netzmasken sind nicht öffentlich
        return $n !== null && !(in_array($n[0], [0, 10, 127], true) || $n[0] >= 224 || ($n[0] === 172 && $n[1] >= 16 && $n[1] <= 31)
            || ($n[0] === 192 && $n[1] === 168) || ($n[0] === 169 && $n[1] === 254) || ($n[0] === 100 && $n[1] >= 64 && $n[1] <= 127));
    }

    private function filterValue(string $value, string $key = ''): string
    {
        if ($value === '') {
            return $value;
        }
        if (strpos($value, '-----BEGIN') !== false) {
            $this->hit('Value (PEM block)');
            return self::MASK;
        }
        if (preg_match('/\beyJ[A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]*/', $value)) {
            $this->hit('Value (JWT)');
            return self::MASK;
        }
        $out = preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9+\/=._\-]{6,}/i', '$1 ' . self::MASK, $value, -1, $n);
        if ($n > 0) {
            $this->hit('Value (authorization)');
        }
        // Zugangsdaten in URLs, Passwort darf / und @ enthalten: scheme://user:pa/ss@host
        $out = preg_replace('#([a-z][a-z0-9+.\-]*://)[^\s/@:]*:[^\s]*@#i', '$1***@', $out, -1, $n);
        if ($n > 0) {
            $this->hit('Value (credentials in URL)');
        }
        // Nur Benutzer in der URL: scheme://user@host
        $out = preg_replace('#([a-z][a-z0-9+.\-]*://)(?!\*\*\*@)[^/\s@]+@#i', '$1***@', $out, -1, $n);
        if ($n > 0) {
            $this->hit('Value (credentials in URL)');
        }
        // Hook-Adressen sind oft ohne Anmeldung erreichbar: Name und Parameter entfernen
        $out = preg_replace('~(/hook/)(?!\*\*\*)[^\s"\'<>]+~i', '$1***', $out, -1, $n);
        if ($n > 0) {
            $this->hit('Value (hook address)');
        }
        // Geheime Query-Parameter
        $out = preg_replace_callback('/([?&])([^=&\s#]+)=([^&\s#]*)/', function ($m) {
            // „k“ ist mal ein Schlüssel, mal ein Suchwort: nur Zufälliges aus Buchstaben und Ziffern entfernen
            $short = strtolower($m[2]) === 'k' && preg_match('/^(?=.*\d)(?=.*[a-z])[\w\-]{8,}$/i', $m[3]);
            if ($m[3] !== '' && ($short || preg_match(self::SECRET_QUERY, $m[2]) || preg_match(self::SECRET_KEY, $m[2]))) {
                $this->hit('Value (URL parameter)');
                return $m[1] . $m[2] . '=***';
            }
            return $m[0];
        }, $out);
        $out = $this->filterAddresses($this->filterPrivate($out), $key);
        // „X-API-Key: abc“, „password=abc“, „--password abc“ in freiem Text
        $out = $this->filterAssignments($out);
        // Lange Zufallszeichenketten
        $out = preg_replace_callback('/[A-Za-z0-9+\/=_\-]{32,}/', function ($m) {
            $s = $m[0];
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $s)) {
                return $s; // GUID
            }
            // Pfad aus lauter Wörtern wie „WP/main/Z1_Heat_Curve_Low“: in jedem Stück einheitlich geschrieben, höchstens kurze Nummern
            if (strpos($s, '/') > 0 && preg_match('~^(?>(?:[A-Za-z]?[a-z]{1,13}|[A-Z]{1,8}|[A-Za-z]{1,2}\d{1,2}|\d{1,3})(?:[/_\-]|$))+$~', $s)) {
                return $s;
            }
            if (preg_match('/[0-9]/', $s) && preg_match('/[A-Za-z]/', $s)) {
                $this->hit('Value (long random string)');
                return self::MASK;
            }
            return $s;
        }, $out);
        return $out;
    }

    private function filterAssignments(string $text): string
    {
        $mask = function (string $value): string {
            $plain = trim($value, " \t\\\"',;");
            // Schalterwerte und bereits Gefiltertes stehen lassen
            if ($plain === '' || preg_match('/^(true|false|null|ja|nein)$/i', $plain) || strncmp($plain, '***', 3) === 0) {
                return $value;
            }
            $this->hit('Value (assignment in text)');
            return self::MASK;
        };
        $out = preg_replace_callback(self::TEXT_SECRET, function ($m) use ($mask) {
            $value = $m[4];
            $rest = '';
            // Ohne Anführungszeichen endet „name=wert“ am Leerzeichen/Trenner, „Name: Wert“ am Zeilenende
            if ($m[2] === '=' && !preg_match('/^\\\\*["\']/', $value) && preg_match('/^([^\s&;]+)(.*)$/su', $value, $v)) {
                $value = $v[1];
                $rest = $this->filterAssignments($v[2]);
            }
            return $m[1] . $m[2] . $m[3] . $mask($value) . $rest;
        }, $text);
        if ($out === null) {
            // Kein gültiges UTF-8 oder Musterfehler: lieber alles entfernen
            $this->hit('Value (cannot be checked)');
            return self::MASK;
        }
        return (string) preg_replace_callback(self::TEXT_OPTION, fn ($m) => $m[1] . $mask($m[2]), $out);
    }
}
