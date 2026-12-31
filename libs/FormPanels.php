<?php

declare(strict_types=1);

/**
 * Feste Bereiche des Formulars nach der gemeinsamen Regel aller DG65-Module (SUITE.md, „Einheitliche Formular-Optik“):
 * Wozu, Neuigkeiten, Dokumentation und Hilfe, Fachbereiche mit wählbarem Aufbau, Über dieses Modul.
 *
 * Feste Texte bleiben englisch, die Konsole übersetzt sie selbst über locale.json. Nur Texte mit eingesetzten Werten
 * und Listenzellen laufen durch ADOK_Text::t().
 *
 * „Feedback im Symcon-Forum“ erscheint nur, wenn FORUM_URL im Modul gesetzt ist.
 */
trait ADOK_FormPanels
{
    /** Neuigkeiten je Version, beginnend mit der ersten veröffentlichten, neueste zuletzt */
    private static array $news = [
        '0.2.0' => [
            '• First published version: technical manual, operator manual, service record and change report.',
            '• The operator manual describes the installation room by room and also contains weak batteries, a maintenance plan and expiring licenses.',
            '• The service record compares what was ordered with what is found in the installation, without prices.',
        ],
        '0.3.0' => [
            '• “Save handover state” now also freezes the technical manual and the operator manual. The service record lists their checksums above the signatures, “Check documents” shows later changes.',
            '• The technical manual lists license, manufacturer with e-mail address, private and commercial use and price of all installed modules. Prices are entered in the form.',
            '• The web addresses of the module authors are readable again in the technical manual.',
        ],
        '0.4.0' => [
            '• All documents are now PDF files, also the technical manual and the change report. The next run replaces the previous HTML files, please set links to them again.',
            '• Every document now lists the modules used with manufacturer, license, use and price. Prices entered in the form therefore also appear in the documents for the operator.',
            '• The technical manual has a table of contents and is more compact. Settings longer than 600 characters are shortened.',
        ],
        '0.5.0' => [
            '• New setup assistant from Symcon 9.1: company, installation, rooms and summary on four pages. It only fills in the form, nothing is saved until you apply the changes.',
            '• With several Raumstruktur instances, the line about the rooms no longer warns about an inactive one when another is active.',
        ],
    ];

    protected function registerPanels(): void
    {
        $this->RegisterAttributeBoolean('PurposeIntroGone', false);
        $this->RegisterAttributeBoolean('ForumHintGone', false);
        $this->RegisterAttributeString('SeenNews', ''); // zuletzt bestätigte Version
        $this->RegisterAttributeString('FormLayoutResetOf', ''); // Prüfsumme des Aufbaus, der nach „Auf Standard“ nicht mehr gilt
        $this->RegisterPropertyString('FormLayout', '[]');
    }

    public function AckPurposeIntro(): void
    {
        $this->WriteAttributeBoolean('PurposeIntroGone', true);
        $this->UpdateFormField('PurposeIntroPanel', 'visible', false);
    }

    public function AckNews(): void
    {
        $this->WriteAttributeString('SeenNews', (string) preg_replace('/-.*$/', '', (string) ($this->library()['Version'] ?? array_key_last(self::$news))));
        $this->UpdateFormField('NewsPanel', 'visible', false);
    }

    /** Zeigt die letzten drei Versionen mit Neuigkeiten noch einmal. */
    public function ShowNews(): void
    {
        $versions = array_keys(self::$news);
        $this->WriteAttributeString('SeenNews', (string) ($versions[count($versions) - 4] ?? ''));
        $this->ReloadForm();
    }

    public function AckForumHint(): void
    {
        $this->WriteAttributeBoolean('ForumHintGone', true);
        $this->UpdateFormField('ForumHintPanel', 'visible', false);
    }

    /** Die Einstellung gehört dem Nutzer und bleibt unangetastet: Ein Attribut merkt sich, welcher Stand nicht mehr gilt. */
    public function ResetFormLayout(): string
    {
        $this->useTexts();
        $this->WriteAttributeString('FormLayoutResetOf', md5((string) $this->ReadPropertyString('FormLayout')));
        $this->ReloadForm();
        return ADOK_Text::t('✅ Reset to default. The form now shows the default layout.');
    }

    private function purposePanel(): ?array
    {
        if ((bool) $this->ReadAttributeBoolean('PurposeIntroGone')) {
            return null;
        }
        return ['type' => 'ExpansionPanel', 'name' => 'PurposeIntroPanel', 'expanded' => true, 'caption' => '👋  What is this module for?', 'items' => [
            ['type' => 'Label', 'caption' => 'This module documents a Symcon installation at the push of a button: a technical manual for professionals and an easily understandable operator manual, sorted by rooms.'],
            ['type' => 'Label', 'caption' => 'The benefit: whoever takes over, operates or maintains the system finds everything in one place. If the handover state is saved, a report later shows what has changed since then.'],
            ['type' => 'Button', 'caption' => 'Got it – don\'t show again', 'onClick' => 'ADOK_AckPurposeIntro($id);'],
        ]];
    }

    private function newsPanel(): ?array
    {
        $seen = (string) $this->ReadAttributeString('SeenNews');
        $new = array_filter(self::$news, fn ($version) => $seen === '' || version_compare((string) $version, $seen, '>'), ARRAY_FILTER_USE_KEY);
        if (!$new) {
            return null;
        }
        $items = [];
        foreach (array_reverse($new, true) as $version => $lines) {
            $items[] = ['type' => 'Label', 'bold' => true, 'caption' => ADOK_Text::t('Version %s', (string) $version)];
            foreach ($lines as $line) {
                $items[] = ['type' => 'Label', 'caption' => $line];
            }
        }
        $items[] = ['type' => 'Button', 'caption' => 'Got it – don\'t show again', 'onClick' => 'ADOK_AckNews($id);'];
        return ['type' => 'ExpansionPanel', 'name' => 'NewsPanel', 'expanded' => true, 'caption' => ADOK_Text::t('🆕  New up to version %s', (string) array_key_last($new)), 'items' => $items];
    }

    private function docPanel(): array
    {
        $library = $this->library();
        return ['type' => 'ExpansionPanel', 'name' => 'DocPanel', 'expanded' => false, 'caption' => '📖  Documentation & help', 'items' => [
            ['type' => 'Label', 'caption' => ADOK_Text::t('Version %s (build %s)', (string) ($library['Version'] ?? '?'), (string) ($library['Build'] ?? '?'))],
            ['type' => 'Label', 'caption' => 'How it works: fill in letterhead and installation, choose the category with the rooms, click “Apply” and then “Create documentation” at the bottom. The run only reads and changes nothing in the installation.'],
            ['type' => 'Label', 'caption' => 'The technical manual contains object IDs, addresses and settings and is meant for professionals. The operator manual contains none of this and can be handed to the residents.'],
            ['type' => 'Label', 'caption' => 'Credentials are removed while reading. Please look through the technical manual once before passing it on.'],
            ['type' => 'Label', 'caption' => 'If a device is recognized as a socket, it only switches the power. The module recognizes this by its own power and energy measurement or by the name.'],
            ['type' => 'Button', 'caption' => 'To the documentation', 'onClick' => "echo '" . self::REPO_URL . "/blob/main/README.md';", 'link' => true],
            ['type' => 'Button', 'caption' => '🆕  Show news again', 'onClick' => 'ADOK_ShowNews($id);'],
        ]];
    }

    private function forumPanel(): ?array
    {
        if (self::FORUM_URL === '' || (bool) $this->ReadAttributeBoolean('ForumHintGone')) {
            return null;
        }
        return ['type' => 'ExpansionPanel', 'name' => 'ForumHintPanel', 'expanded' => true, 'caption' => '💬  Feedback in the Symcon forum', 'items' => [
            ['type' => 'Label', 'caption' => 'DG65-Toolkit Anlagendoku is in beta — feedback, bugs and wishes are explicitly welcome in the forum thread.'],
            ['type' => 'Button', 'caption' => 'To the forum thread', 'onClick' => "echo '" . self::FORUM_URL . "';", 'link' => true],
            ['type' => 'Button', 'caption' => 'Got it – don\'t show again', 'onClick' => 'ADOK_AckForumHint($id);'],
        ]];
    }

    private function licensePanel(): array
    {
        return ['type' => 'ExpansionPanel', 'expanded' => false, 'caption' => '🧡  About this module', 'items' => [
            ['type' => 'Label', 'caption' => 'Born from real enthusiasm for my own installation — and a few evenings of typing. Still: hobby software or not, this is intellectual property and real work went into it.'],
            ['type' => 'Label', 'caption' => 'License: PolyForm Noncommercial 1.0.0 — free for private and non-commercial use; commercial use requires a separate license from the rights holder.'],
            ['type' => 'Button', 'caption' => 'View license text', 'onClick' => "echo '" . self::REPO_URL . "/blob/main/LICENSE';", 'link' => true],
            ['type' => 'Label', 'caption' => 'Commercial use or questions about the license? Just get in touch: dietmar@gureth.eu'],
            ['type' => 'Label', 'caption' => 'Do you like the module and would still like to leave something? I am happy about a small donation — completely voluntary, nothing required in return.'],
            ['type' => 'Button', 'caption' => '☕  Donate via PayPal', 'onClick' => "echo 'https://paypal.me/DietmarGureth';", 'link' => true],
        ]];
    }

    /**
     * Fachbereiche in der vom Nutzer gewählten Reihenfolge und Darstellung, dahinter der Bereich zum Einstellen.
     *
     * @param array $panels Fachbereiche aus form.json, der Schlüssel im Aufbau ist ihr Name
     */
    private function arrangePanels(array $panels): array
    {
        $raw = (string) $this->ReadPropertyString('FormLayout');
        if ((string) $this->ReadAttributeString('FormLayoutResetOf') === md5($raw)) {
            $raw = '[]';
        }
        $rows = json_decode($raw, true);
        $saved = array_column(array_filter(is_array($rows) ? $rows : [], fn ($r) => is_array($r) && isset($r['Key'])), null, 'Key');

        $list = [];
        foreach (array_values($panels) as $n => $panel) {
            $r = $saved[$panel['name']] ?? [];
            // Bei Widerspruch gilt: ausgeblendet vor zugeklappt vor aufgeklappt, kein Haken = Standard
            $hidden = !empty($r['Hidden']);
            $closed = !$hidden && !empty($r['Closed']);
            $opened = !$hidden && !$closed && !empty($r['Opened']);
            if ($hidden) {
                $panel['visible'] = false; // nie weglassen, sonst gehen die Werte beim „Übernehmen“ verloren
            } elseif ($closed || $opened) {
                $panel['expanded'] = $opened;
            }
            $list[] = ['pos' => isset($r['Pos']) ? max(1, min(99, (int) $r['Pos'])) : $n + 1, 'n' => $n, 'panel' => $panel,
                'row' => ['Key' => $panel['name'], 'Panel' => ADOK_Text::t($panel['caption']), 'Opened' => $opened, 'Closed' => $closed, 'Hidden' => $hidden]];
        }
        usort($list, fn ($a, $b) => [$a['pos'], $a['n']] <=> [$b['pos'], $b['n']]);
        return array_merge(array_column($list, 'panel'), [$this->layoutPanel(array_map(fn ($l) => $l['row'] + ['Pos' => $l['pos']], $list))]);
    }

    private function layoutPanel(array $rows): array
    {
        $hidden = array_column(array_filter($rows, fn ($r) => $r['Hidden']), 'Panel');
        $items = [
            ['type' => 'Label', 'caption' => 'Here you decide which sections are expanded when the form opens and in which order they appear. Symcon does not remember this itself. It takes effect after “Apply” the next time the form is opened.'],
            ['type' => 'Label', 'caption' => 'No tick means default. “Hidden” only removes a section from the display, its settings are kept and keep working. If several ticks are set, “Hidden” beats “Collapsed” beats “Expanded”. With equal positions the default order stays. The sections at the top (purpose, documentation) and at the bottom (about this module) are fixed.'],
            ['type' => 'List', 'name' => 'FormLayout', 'caption' => 'Sections', 'rowCount' => count($rows), 'add' => false, 'delete' => false, 'loadValuesFromConfiguration' => false, 'values' => $rows, 'columns' => [
                ['caption' => 'Section', 'name' => 'Panel', 'width' => 'auto', 'add' => ''],
                ['caption' => 'Key', 'name' => 'Key', 'width' => '0px', 'visible' => false, 'add' => '', 'save' => true],
                ['caption' => 'Expanded', 'name' => 'Opened', 'width' => '110px', 'add' => false, 'edit' => ['type' => 'CheckBox']],
                ['caption' => 'Collapsed', 'name' => 'Closed', 'width' => '110px', 'add' => false, 'edit' => ['type' => 'CheckBox']],
                ['caption' => '🙈 Hidden', 'name' => 'Hidden', 'width' => '130px', 'add' => false, 'edit' => ['type' => 'CheckBox']],
                ['caption' => 'Position', 'name' => 'Pos', 'width' => '100px', 'add' => 1, 'edit' => ['type' => 'NumberSpinner', 'minimum' => 1, 'maximum' => 99]],
            ]],
            ['type' => 'Button', 'caption' => '↩️ Reset to default', 'onClick' => 'echo ADOK_ResetFormLayout($id);'],
        ];
        if ($hidden) {
            array_unshift($items, ['type' => 'Label', 'caption' => ADOK_Text::t('🙈 Hidden: %s. To show a section again, remove its tick at “Hidden”.', implode(', ', $hidden))]);
        }
        return ['type' => 'ExpansionPanel', 'name' => 'LayoutPanel', 'expanded' => false, 'items' => $items,
            'caption' => $hidden ? ADOK_Text::t('🪟  Form: layout (%d hidden)', count($hidden)) : '🪟  Form: layout'];
    }
}
