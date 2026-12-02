<?php

namespace App\Helpers;

class StrikeDetailsHelper
{
    const LEGACY_FEEDBACK_NOTE = 'se tocaron teclas prohibidas en la retro y es un bloqueo grabe';

    /**
     * Encode structured strike details into JSON for user_strike_histories.details (TEXT).
     *
     * @param  array  $data
     * @return string
     */
    public static function encode(array $data)
    {
        $feedbackMode = !empty($data['feedback_mode']);
        $graveBlock = isset($data['grave_block']) ? (bool) $data['grave_block'] : $feedbackMode;

        $modifiers = [];
        if (isset($data['modifiers']) && is_array($data['modifiers'])) {
            foreach ($data['modifiers'] as $mod) {
                $cleanMod = self::clean($mod, 24);
                if ($cleanMod !== null && !in_array($cleanMod, $modifiers, true)) {
                    $modifiers[] = $cleanMod;
                }
            }
        }

        $summary = self::clean(isset($data['summary']) ? $data['summary'] : null, 250);
        if ($summary === null) {
            $summary = self::clean(isset($data['action']) ? $data['action'] : null, 190);
        }
        if ($summary === null) {
            $summary = 'Actividad sospechosa';
        }

        $payload = [
            'v' => 2,
            'summary' => $summary,
            'key' => self::clean(isset($data['key']) ? $data['key'] : null, 40),
            'code' => self::clean(isset($data['code']) ? $data['code'] : null, 40),
            'combo' => self::clean(isset($data['combo']) ? $data['combo'] : null, 80),
            'modifiers' => $modifiers,
            'event_type' => self::clean(isset($data['event_type']) ? $data['event_type'] : null, 30),
            'screen' => self::clean(isset($data['screen']) ? $data['screen'] : null, 120),
            'screen_type' => self::clean(isset($data['screen_type']) ? $data['screen_type'] : null, 40),
            'course' => self::clean(isset($data['course']) ? $data['course'] : null, 180),
            'resource' => self::clean(isset($data['resource']) ? $data['resource'] : null, 180),
            'location_detail' => self::clean(isset($data['location_detail']) ? $data['location_detail'] : null, 120),
            'url' => self::clean(isset($data['url']) ? $data['url'] : null, 300),
            'points' => isset($data['points']) ? (int) $data['points'] : null,
            'total_strikes' => isset($data['total_strikes']) ? (int) $data['total_strikes'] : null,
            'feedback_mode' => $feedbackMode,
            'grave_block' => $graveBlock,
            'source' => self::clean(isset($data['source']) ? $data['source'] : 'production', 20) ?: 'production',
            'client' => self::clean(isset($data['client']) ? $data['client'] : null, 20),
            'os' => self::clean(isset($data['os']) ? $data['os'] : null, 20),
        ];

        if ($graveBlock) {
            $payload['legacy_note'] = self::LEGACY_FEEDBACK_NOTE;
        }

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return is_string($encoded) ? $encoded : $summary;
    }

    /**
     * Decode structured JSON v2 or legacy plain-text details into a normalized array.
     *
     * @param  string|null  $raw
     * @param  string|null  $action
     * @return array
     */
    public static function decode($raw, $action = null)
    {
        $rawText = trim((string) $raw);
        $decoded = null;

        if ($rawText !== '' && substr($rawText, 0, 1) === '{') {
            $candidate = json_decode($rawText, true);
            if (is_array($candidate) && (int) (isset($candidate['v']) ? $candidate['v'] : 0) === 2) {
                $decoded = $candidate;
            }
        }

        if ($decoded !== null) {
            $feedbackMode = !empty($decoded['feedback_mode']);
            $graveBlock = isset($decoded['grave_block']) ? (bool) $decoded['grave_block'] : $feedbackMode;
            $summary = self::clean(isset($decoded['summary']) ? $decoded['summary'] : null, 250);
            if ($summary === null) {
                $summary = self::clean($action, 190) ?: 'Actividad sospechosa';
            }

            $combo = self::clean(isset($decoded['combo']) ? $decoded['combo'] : null, 80);
            if ($combo === null) {
                $combo = self::inferCombo($action, $rawText);
            }

            return [
                'is_structured' => true,
                'summary' => $summary,
                'key' => self::clean(isset($decoded['key']) ? $decoded['key'] : null, 40),
                'code' => self::clean(isset($decoded['code']) ? $decoded['code'] : null, 40),
                'combo' => $combo,
                'modifiers' => (isset($decoded['modifiers']) && is_array($decoded['modifiers'])) ? array_values($decoded['modifiers']) : [],
                'event_type' => self::clean(isset($decoded['event_type']) ? $decoded['event_type'] : null, 30),
                'screen' => self::clean(isset($decoded['screen']) ? $decoded['screen'] : null, 120),
                'screen_type' => self::clean(isset($decoded['screen_type']) ? $decoded['screen_type'] : null, 40),
                'course' => self::clean(isset($decoded['course']) ? $decoded['course'] : null, 180),
                'resource' => self::clean(isset($decoded['resource']) ? $decoded['resource'] : null, 180),
                'location_detail' => self::clean(isset($decoded['location_detail']) ? $decoded['location_detail'] : null, 120),
                'url' => self::clean(isset($decoded['url']) ? $decoded['url'] : null, 300),
                'points' => isset($decoded['points']) ? (int) $decoded['points'] : null,
                'total_strikes' => isset($decoded['total_strikes']) ? (int) $decoded['total_strikes'] : null,
                'feedback_mode' => $feedbackMode,
                'grave_block' => $graveBlock,
                'source' => self::clean(isset($decoded['source']) ? $decoded['source'] : null, 20),
                'client' => self::clean(isset($decoded['client']) ? $decoded['client'] : null, 20),
                'os' => self::clean(isset($decoded['os']) ? $decoded['os'] : null, 20),
                'raw_details' => $rawText,
            ];
        }

        $isLegacyGrave = $rawText !== '' && stripos($rawText, 'retro') !== false && stripos($rawText, 'grabe') !== false;
        $legacyPoints = null;
        if (preg_match('/Points:\s*(\d+)/i', $rawText, $m)) {
            $legacyPoints = (int) $m[1];
        } elseif ($isLegacyGrave) {
            $legacyPoints = 100;
        }

        return [
            'is_structured' => false,
            'summary' => $rawText !== '' ? $rawText : (self::clean($action, 190) ?: 'Actividad sospechosa'),
            'key' => null,
            'code' => null,
            'combo' => self::inferCombo($action, $rawText),
            'modifiers' => [],
            'event_type' => null,
            'screen' => $isLegacyGrave ? 'Retroalimentación de Simulador' : null,
            'screen_type' => $isLegacyGrave ? 'feedback' : null,
            'course' => null,
            'resource' => null,
            'location_detail' => null,
            'url' => null,
            'points' => $legacyPoints,
            'total_strikes' => null,
            'feedback_mode' => $isLegacyGrave,
            'grave_block' => $isLegacyGrave,
            'source' => null,
            'client' => null,
            'os' => null,
            'raw_details' => $rawText,
        ];
    }

    /**
     * Render XSS-safe <kbd> badges for a key combination.
     *
     * @param  string|null  $combo
     * @param  string  $kbdClass
     * @return string
     */
    public static function renderKeyBadgesHtml($combo, $kbdClass = 'kbd-key')
    {
        if (!$combo) {
            return '';
        }

        $parts = preg_split('/\s+\+\s+/', trim((string) $combo));
        $htmlParts = [];

        foreach ($parts as $part) {
            $cleanPart = trim($part);
            if ($cleanPart !== '') {
                $htmlParts[] = '<kbd class="' . e($kbdClass) . '">' . e($cleanPart) . '</kbd>';
            }
        }

        return implode(' <span class="text-muted">+</span> ', $htmlParts);
    }

    /**
     * @param  mixed  $value
     * @param  int  $maxLength
     * @return string|null
     */
    private static function clean($value, $maxLength)
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $str = trim(strip_tags((string) $value));
        if ($str === '') {
            return null;
        }

        return mb_substr($str, 0, $maxLength);
    }

    /**
     * @param  string|null  $action
     * @param  string|null  $rawText
     * @return string|null
     */
    private static function inferCombo($action, $rawText)
    {
        $act = strtolower(trim((string) $action));
        $raw = strtolower(trim((string) $rawText));

        if ($act === 'right click' || strpos($raw, 'clic derecho') !== false) {
            return 'Clic Derecho';
        }
        if ($act === 'f12' || strpos($raw, 'f12') !== false) {
            return 'F12';
        }
        if ($act === 'devtools' || strpos($raw, 'inspeccionar') !== false) {
            return 'Ctrl + Shift + I/J/C';
        }
        if (strpos($act, 'printscreen') !== false || strpos($raw, 'imprpant') !== false || strpos($raw, 'printscreen') !== false) {
            return 'ImprPant';
        }
        if ($act === 'snipping tool' || strpos($raw, 'recorte') !== false) {
            return 'Win + Shift + S';
        }
        if ($act === 'mac screenshot') {
            return 'Cmd + Shift + 3/4/5';
        }
        if ($act === 'copy' || strpos($raw, 'ctrl+c') !== false) {
            return 'Ctrl + C';
        }
        if ($act === 'paste' || strpos($raw, 'ctrl+v') !== false) {
            return 'Ctrl + V';
        }
        if ($act === 'cut' || strpos($raw, 'ctrl+x') !== false) {
            return 'Ctrl + X';
        }
        if ($act === 'save' || strpos($raw, 'ctrl+s') !== false) {
            return 'Ctrl + S';
        }
        if ($act === 'view source' || strpos($raw, 'ctrl+u') !== false) {
            return 'Ctrl + U';
        }
        if ($act === 'shortcut print' || strpos($raw, 'ctrl+p') !== false) {
            return 'Ctrl + P';
        }
        if ($act === 'shift') {
            return 'Shift';
        }

        return null;
    }
}
