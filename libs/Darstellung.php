<?php

declare(strict_types=1);

namespace SymconEnigma2;

/**
 * Darstellungen der Statusvariablen (IP-Symcon ab 9.1).
 *
 * Wo IP-Symcon eine passende Vorlage mitbringt (Lautstaerke, Stumm,
 * Leistung, Spannung, Prozent ...), verweist die Variable darauf, statt
 * Einheit, Nachkommastellen und Icon selbst festzulegen (pVorlage). Aendert
 * IP-Symcon eine Vorlage, zieht die Variable mit. Alles andere bekommt eine
 * eigene Darstellung: nur lesbar pWert, pAufz, pBool, pText, pZeit, pDauer,
 * mit Aktion pSchalter und pAuswahl. Schalter, Schieber und Aufzaehlung
 * verlangen eine Aktion an der Variable; das Modul setzt sie nach
 * registriereVariable() mit MaintainAction().
 *
 * Seit 9.1 prueft IP-Symcon die Parameter streng: Ein unbekannter Schluessel
 * oder ein falscher Typ ist ein Fehler, und die ganze Instanz wird beim
 * Start nicht angelegt. Zwei Dinge prueft IP-Symcon nicht und zeigt dann
 * stillschweigend nichts oder Standardwerte:
 * - Icon-Namen. Gueltig sind die Namen von Font Awesome (klein, mit
 *   Bindestrich, z. B. "solar-panel").
 * - Vorlagen. Deshalb immer die Konstanten VARIABLE_TEMPLATE_* nehmen, nie
 *   eine GUID von Hand.
 *
 * Die Datei ist in SymconAppleTV, SymconBroadlink und SymconEnigma2 gleich,
 * bis auf den Namensraum. Sie ist die Fassung aus SymconSolakonONE,
 * erweitert um pSchalter, pAuswahl, Vorlagen fuer andere Darstellungen als
 * "Wert" und die alten Icon-Namen Menu, Speaker und Tv. Nicht jedes Modul
 * braucht jede Funktion.
 */
trait Darstellung
{
    /**
     * Icon-Namen aus dem alten WebFront, die fruehere Fassungen der eigenen
     * Module benutzt haben, teils am Objekt. Dort verdecken sie das Icon der
     * Darstellung und werden deshalb einmal entfernt, s. registriereVariable().
     */
    private const ALTE_ICONS = ['Alert', 'Battery', 'Car', 'Clock', 'Electricity', 'EnergyProduction', 'EnergySolar',
        'Gauge', 'Hourglass', 'Information', 'Lightning', 'Lock', 'Menu', 'Network', 'Notebook', 'Ok', 'Power',
        'Remote', 'Speaker', 'Speedo', 'Temperature', 'Tv', 'Warning'];

    /**
     * Statusvariable anlegen oder ihre Darstellung nachziehen.
     *
     * Das Icon steht in der Darstellung (beim Schalter als ICON_TRUE).
     * Datum/Zeit und Dauer kennen dort keins; bei ihnen setzt das Modul es
     * einmal am Objekt, wenn die Variable neu ist. Ein Icon am Objekt hat
     * Vorrang vor der Darstellung und laesst sich in der Konsole frei
     * aendern.
     */
    private function registriereVariable(string $ident, string $name, int $typ, array $darstellung, int $position): void
    {
        $objektIcon = '';
        $mitIcon = [VARIABLE_PRESENTATION_VALUE_PRESENTATION, VARIABLE_PRESENTATION_SLIDER, VARIABLE_PRESENTATION_ENUMERATION];
        if (!in_array($darstellung['PRESENTATION'], $mitIcon, true)) {
            $objektIcon = (string) ($darstellung['ICON'] ?? '');
            unset($darstellung['ICON']);
        }
        // Grenzen und Schrittweite muessen den Typ der Variable haben, bei
        // Ganzzahlen also int statt float.
        foreach (['MIN', 'MAX', 'STEP_SIZE'] as $grenze) {
            if (isset($darstellung[$grenze])) {
                $darstellung[$grenze] = $typ === VARIABLETYPE_INTEGER
                    ? (int) round($darstellung[$grenze]) : (float) $darstellung[$grenze];
            }
        }

        $neu = match ($typ) {
            VARIABLETYPE_BOOLEAN => $this->RegisterVariableBoolean($ident, $name, $darstellung, $position),
            VARIABLETYPE_INTEGER => $this->RegisterVariableInteger($ident, $name, $darstellung, $position),
            VARIABLETYPE_FLOAT   => $this->RegisterVariableFloat($ident, $name, $darstellung, $position),
            default              => $this->RegisterVariableString($ident, $name, $darstellung, $position),
        };

        $id = $this->GetIDForIdent($ident);
        if ($id === false) {
            return;
        }
        $ist = IPS_GetObject($id)['ObjectIcon'];
        if ($neu ? $objektIcon !== '' : in_array($ist, self::ALTE_ICONS, true)) {
            IPS_SetIcon($id, $objektIcon);
        }
    }

    /**
     * Vorlage von IP-Symcon. Jede gehoert zu einer Darstellung; ohne Angabe
     * ist es "Wert", bei VARIABLE_TEMPLATE_SLIDER_* und _SWITCH_* gehoert
     * VARIABLE_PRESENTATION_SLIDER bzw. _SWITCH als $darstellung dazu.
     * $abweichend ersetzt einzelne Parameter der Vorlage, z. B.
     * ['ICON' => 'solar-panel', 'MAX' => 2400]. Die Vorlage "Leistung" zeigt ab 1000 W in kW; mit
     * 'INTERVALS_ACTIVE' => false bleibt es bei W (fuer Werte mit Vorzeichen,
     * weil die Vorlage nur positive Werte umrechnet).
     */
    private static function pVorlage(string $vorlage, array $abweichend = [], string $darstellung = VARIABLE_PRESENTATION_VALUE_PRESENTATION): array
    {
        return ['PRESENTATION' => $darstellung, 'TEMPLATE' => $vorlage] + $abweichend;
    }

    /** Schalter mit Aktion, dasselbe Icon fuer Ein und Aus. */
    private static function pSchalter(string $icon): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH, 'ICON_TRUE' => $icon, 'ICON_FALSE' => $icon,
                'USE_ICON_FALSE' => false, 'USAGE_TYPE' => 0];
    }

    /**
     * Aufzaehlung mit Aktion fuer eine Textvariable (Wert => Beschriftung).
     * Die Farbe heisst hier "Color", in der Darstellung "Wert" dagegen
     * "ColorValue". PHP macht aus Schluesseln wie "123" Ganzzahlen, die
     * IP-Symcon bei Textvariablen ablehnt; deshalb die Umwandlung.
     */
    private static function pAuswahl(array $optionen, string $icon): array
    {
        $o = [];
        foreach ($optionen as $wert => $text) {
            $o[] = ['Value' => (string) $wert, 'Caption' => (string) $text, 'IconActive' => false, 'IconValue' => '', 'Color' => -1];
        }
        return ['PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION, 'OPTIONS' => json_encode($o), 'ICON' => $icon, 'LAYOUT' => 0];
    }

    /** Zahl mit Einheit, fuer die es keine Vorlage gibt (kWh, mV, °C am Geraet). */
    private static function pWert(string $suffix, int $digits, string $icon, float $min = 0.0, float $max = 0.0): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => $suffix, 'DIGITS' => $digits,
                'ICON' => $icon, 'MIN' => $min, 'MAX' => $max];
    }

    /**
     * Feste Texte fuer Ganzzahlen. Nicht die Darstellung "Aufzaehlung": Die
     * verlangt eine Aktion an der Variable, und ohne Aktion zeigt die
     * Kachel-Visualisierung nur die rohe Zahl. Die Darstellung "Wert" kennt
     * fuer Ganzzahlen Intervalle mit festem Text.
     */
    private static function pAufz(array $optionen, string $icon): array
    {
        $iv = [];
        foreach ($optionen as $wert => $text) {
            $iv[] = ['IntervalMinValue' => $wert, 'IntervalMaxValue' => $wert, 'ConstantActive' => true, 'ConstantValue' => $text,
                     'ConversionFactor' => 1, 'PrefixActive' => false, 'PrefixValue' => '', 'IconActive' => false, 'IconValue' => '',
                     'ColorActive' => false, 'ColorValue' => -1, 'ContentColorActive' => false, 'ContentColorValue' => -1,
                     'SuffixActive' => false, 'SuffixValue' => '', 'DigitsActive' => false, 'DigitsValue' => 0];
        }
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON' => $icon, 'DIGITS' => 0,
                'INTERVALS_ACTIVE' => true, 'INTERVALS' => json_encode($iv)];
    }

    /**
     * Feste Texte fuer Ja/Nein-Werte, aus demselben Grund wie pAufz. Ohne
     * Aktion zeigte die Kachel-Visualisierung sonst ein rotes "Aus".
     */
    private static function pBool(string $aus, string $an, string $icon): array
    {
        $o = [];
        foreach ([[false, $aus], [true, $an]] as [$wert, $text]) {
            $o[] = ['Value' => $wert, 'Caption' => $text, 'IconActive' => false, 'IconValue' => '',
                    'ColorActive' => false, 'ColorValue' => -1, 'ContentColorActive' => false, 'ContentColorValue' => -1];
        }
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON' => $icon, 'OPTIONS' => json_encode($o)];
    }

    /** Text. Mehrzeilig fuer Listen, die das Modul mit Zeilenumbruch fuellt. */
    private static function pText(string $icon, bool $mehrzeilig = false): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON' => $icon, 'MULTILINE' => $mehrzeilig];
    }

    /** Zeitpunkt, kurz: Tag und Monat, Stunde und Minute. */
    private static function pZeit(string $icon = 'clock'): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_DATE_TIME, 'DATE' => 2, 'TIME' => 1, 'MONTH_TEXT' => false, 'ICON' => $icon];
    }

    /**
     * Dauer in Sekunden. Format 1 = Minuten und Sekunden, 2 = Stunden,
     * Minuten und Sekunden. Die Vorlagen "Verbleibende Zeit" und "Vergangene
     * Zeit" passen hier nicht: Sie erwarten einen Zeitpunkt in der Variable,
     * keine Sekundenzahl.
     */
    private static function pDauer(int $format = 1, string $icon = 'hourglass-half'): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_DURATION, 'FORMAT' => $format, 'COUNTDOWN_TYPE' => 0,
                'MILLISECONDS' => false, 'ICON' => $icon];
    }
}
