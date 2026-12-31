<?php

declare(strict_types=1);

/**
 * Einrichtungsassistent: vier Seiten in einem Popup (Seiten gibt es ab Symcon 9.1, davor erscheint er nicht).
 *
 * Er füllt nur das offene Formular, gespeichert wird erst mit „Änderungen übernehmen“. Keine Seite sperrt „Weiter“,
 * alle Angaben sind freiwillig. Listen fasst er nicht an.
 *
 * Seitenskripte kennen nur die Felder der eigenen Seite sicher. Jede Seite legt ihre Eingaben deshalb beim „Weiter“ im
 * Attribut WizardDraft ab, die letzte Seite liest nur dort. Fehlt ein Wert, gilt die gespeicherte Einstellung: Der
 * Assistent leert nie ein Feld, das er nicht gesehen hat.
 *
 * Aus den Skripten aufgerufene Funktionen haben keine Standardwerte: Symcon verlangt alle Parameter.
 */
trait ADOK_Wizard
{
    /** Seite => [Feld im Assistenten => [Eigenschaft im Formular, Beschriftung]] */
    private static array $wizardTexts = [
        'company' => [
            'WizardCompany' => ['CompanyName', 'Company'],
            'WizardAddress' => ['CompanyAddress', 'Postal address'],
            'WizardContact' => ['CompanyContact', 'Contact (phone, e-mail)'],
        ],
        'plant' => [
            'WizardPlant'    => ['PlantName', 'System name'],
            'WizardLocation' => ['PlantLocation', 'Location'],
            'WizardOperator' => ['Operator', 'Operator'],
        ],
    ];

    private function wizardButton(): ?array
    {
        if (version_compare((string) IPS_GetKernelVersion(), '9.1', '<')) {
            return null;
        }
        $texts = array_merge(...array_values(self::$wizardTexts));
        $page = function (string $name, string $caption, string $intro): array {
            $items = [['type' => 'Label', 'caption' => $intro]];
            $values = [];
            foreach (self::$wizardTexts[$name] as $field => [$property, $label]) {
                $items[] = ['type' => 'ValidationTextBox', 'name' => $field, 'caption' => $label, 'width' => '500px', 'value' => $this->ReadPropertyString($property)];
                $values[$property] = $field;
            }
            return ['name' => $name, 'caption' => $caption, 'items' => $items,
                'onConfirm' => 'ADOK_UIWizardStore($id, ' . self::wizardJson($values) . ');',
                'onUndo'    => 'ADOK_UIWizardBack($id, "' . $name . '");'];
        };
        $form = array_column($texts, 0, 0) + ['RoomsRootID' => 'RoomsRootID'];

        return ['type' => 'PopupButton', 'name' => 'WizardButton', 'caption' => '🧭 Setup assistant',
            // Nicht gespeicherte Eingaben im Formular mitnehmen, sonst überschreibt der Assistent sie mit dem alten Stand
            'onClick' => 'ADOK_UIWizardOpen($id, ' . self::wizardJson($form) . ');',
            'popup'   => ['caption' => 'Setup assistant', 'width' => '700px', 'pages' => [
                $page('company', 'Step 1 of 4: letterhead', 'Who creates the documentation? The details appear on the first page and as the contact in case of faults. All details are optional.'),
                $page('plant', 'Step 2 of 4: installation', 'Which installation is documented? All details are optional.'),
                ['name' => 'rooms', 'caption' => 'Step 3 of 4: rooms',
                    'items'     => 'return json_decode(ADOK_UIWizardRooms($id), true);',
                    'onConfirm' => 'ADOK_UIWizardStore($id, ' . self::wizardJson(['RoomsRootID' => 'WizardRooms']) . ');',
                    'onUndo'    => '// Nothing to undo'], // ohne Skript wäre „Zurück“ gesperrt
                ['name' => 'summary', 'caption' => 'Step 4 of 4: summary',
                    'items'     => 'return json_decode(ADOK_UIWizardSummary($id), true);',
                    'onConfirm' => 'echo ADOK_UIWizardApply($id);'],
            ]]];
    }

    /** Beim Öffnen: Der Assistent beginnt mit dem, was gerade im Formular steht. */
    public function UIWizardOpen(string $Json): void
    {
        $this->WriteAttributeString('WizardDraft', '{}');
        $this->UIWizardStore($Json);
        $this->wizardStore(['FormRooms' => $this->wizardDraft()['RoomsRootID']]);
        foreach (array_keys(self::$wizardTexts) as $page) {
            $this->UIWizardBack($page);
        }
    }

    /** „Weiter“: Eingaben einer Seite merken. Felder, die die Konsole nicht mitliefert (null), bleiben unverändert. */
    public function UIWizardStore(string $Json): void
    {
        $allowed = ['RoomsRootID' => 0] + array_column(array_merge(...array_values(self::$wizardTexts)), 0, 0);
        $this->wizardStore(array_filter(array_intersect_key((array) json_decode($Json, true), $allowed), 'is_scalar'));
    }

    /** „Zurück“ und Öffnen: gemerkte Eingaben einer Textseite wieder einsetzen. */
    public function UIWizardBack(string $Page): void
    {
        $draft = $this->wizardDraft();
        foreach (self::$wizardTexts[$Page] ?? [] as $field => [$property]) {
            $this->UpdateFormField($field, 'value', $draft[$property]);
        }
    }

    /** Seite „Räume“, beim Anzeigen gebaut. So muss das Auswahlfeld nie per UpdateFormField geändert werden. */
    public function UIWizardRooms(): string
    {
        $this->useTexts();
        $rooms = $this->wizardDraft()['RoomsRootID'];
        return (string) json_encode([
            ['type' => 'Label', 'caption' => ADOK_Text::t('The operator manual is sorted by rooms. Choose the category whose subcategories are your rooms or floors. Without a selection you can simply continue.')],
            ['type' => 'SelectCategory', 'name' => 'WizardRooms', 'caption' => ADOK_Text::t('Category with the rooms'), 'width' => '500px', 'value' => $rooms,
                'onChange' => 'IPS_RequestAction($id, \'WizardRoomsStatus\', $WizardRooms);'],
            ['type' => 'Label', 'name' => 'WizardRoomsStatus'] + $this->wizardRooms($rooms),
        ]);
    }

    /** Letzte Seite: alle Angaben und die nächsten Schritte. */
    public function UIWizardSummary(): string
    {
        $this->useTexts();
        $draft = $this->wizardDraft();
        $items = [];
        foreach (array_merge(...array_values(self::$wizardTexts)) as [$property, $label]) {
            $items[] = ['type' => 'Label', 'caption' => ADOK_Text::t($label) . ': ' . (trim($draft[$property]) !== '' ? trim($draft[$property]) : ADOK_Text::t('not specified'))];
        }
        return (string) json_encode(array_merge($items, [
            ['type' => 'Label'] + $this->wizardRooms($draft['RoomsRootID']),
            ['type' => 'Label', 'bold' => true, 'caption' => ADOK_Text::t('How to continue')],
            ['type' => 'Label', 'caption' => ADOK_Text::t('1. “OK” enters the details in the form.')],
            ['type' => 'Label', 'caption' => ADOK_Text::t('2. Save them with “Apply changes”. Only then do they take effect.')],
            ['type' => 'Label', 'caption' => ADOK_Text::t('3. Click “Create documentation” at the bottom of the form.')],
            ['type' => 'Label', 'caption' => ADOK_Text::t('Ordered scope, maintenance plan, licenses and prices can be added later in the form.')],
        ]));
    }

    /** „OK“: Angaben ins Formular eintragen. Speichern bleibt beim Nutzer. */
    public function UIWizardApply(): string
    {
        $this->useTexts();
        $draft = $this->wizardDraft();
        foreach (array_merge(...array_values(self::$wizardTexts)) as [$property]) {
            $this->UpdateFormField($property, 'value', trim($draft[$property]));
        }
        $rooms = self::objectId($draft['RoomsRootID']);
        if ($rooms !== self::objectId($draft['FormRooms'])) {
            $this->UpdateFormField('RoomsRootID', 'value', $rooms ?: 1); // 1 = „Kein(e)“
            foreach ($this->roomsStatus($rooms) as $field => $value) {
                $this->UpdateFormField('RoomsStatus', $field, $value);
            }
        }
        $this->WriteAttributeString('WizardDraft', '{}');
        return ADOK_Text::t('✅ The details are entered in the form. Please save them with “Apply changes”, then click “Create documentation”.');
    }

    private function wizardStore(array $values): void
    {
        $this->WriteAttributeString('WizardDraft', (string) json_encode($values + (array) json_decode($this->ReadAttributeString('WizardDraft'), true)));
    }

    /** Entwurf, ergänzt um die gespeicherten Einstellungen. */
    private function wizardDraft(): array
    {
        $draft = (array) json_decode($this->ReadAttributeString('WizardDraft'), true);
        $result = [];
        foreach (array_merge(...array_values(self::$wizardTexts)) as [$property]) {
            $result[$property] = (string) ($draft[$property] ?? $this->ReadPropertyString($property));
        }
        foreach (['RoomsRootID', 'FormRooms'] as $key) {
            $result[$key] = (int) ($draft[$key] ?? $this->ReadPropertyInteger('RoomsRootID'));
        }
        return $result;
    }

    /** Statuszeile der Räume, bei eigener Auswahl mit den gefundenen Namen. */
    private function wizardRooms(int $rootId): array
    {
        $status = $this->roomsStatus($rootId);
        $root = self::objectId($rootId);
        $names = $root > 0 && IPS_ObjectExists($root) ? $this->roomNames($root) : [];
        if ($names) {
            $status['caption'] .= ' ' . implode(', ', array_slice($names, 0, 15)) . (count($names) > 15 ? ' …' : '');
        }
        return $status;
    }

    /** Skriptteil: Eigenschaft => Formularfeld als JSON. „?? null“ kennzeichnet Felder, die die Konsole nicht mitliefert. */
    private static function wizardJson(array $fields): string
    {
        return 'json_encode([' . implode(', ', array_map(fn ($property, $field) => '"' . $property . '" => $' . $field . ' ?? null', array_keys($fields), $fields)) . '])';
    }
}
