<?php

namespace App\Services;

class ContentScriptPresenter
{
    /**
     * Convierte el guion markdown en bloques estructurados para grabación y teleprompter.
     * No modifica el guion almacenado; solo estima tiempos cuando faltan.
     *
     * @return array{
     *     blocks: array<int, array{index: int, start: int, end: int, duration: int, duration_label: string, time_label: string, estimated: bool, shot_type: string, say: string, say_html: string, screen: string, screen_html: string, record: string, resources: array<int, string>}>,
     *     total_duration: int,
     *     total_duration_label: string,
     *     has_estimated: bool,
     *     closing_notes: string,
     *     closing_html: string,
     *     word_count: int
     * }
     */
    public function present(?string $script): array
    {
        $script = trim((string) $script);

        if ($script === '') {
            return [
                'blocks' => [],
                'total_duration' => 0,
                'total_duration_label' => '',
                'has_estimated' => false,
                'closing_notes' => '',
                'closing_html' => '',
                'word_count' => 0,
            ];
        }

        $lines = preg_split('/\R/u', $script) ?: [];
        $rawBlocks = [];
        $notes = [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (preg_match('/^\|(.*)\|$/u', $line, $match)) {
                $cells = array_map('trim', explode('|', $match[1]));

                if ($this->isSeparatorRow($cells) || $this->isHeaderRow($cells)) {
                    continue;
                }

                if (count($cells) < 2) {
                    continue;
                }

                if (count($cells) >= 3) {
                    [$timeRaw, $screen, $say] = [$cells[0], $cells[1], $cells[2]];
                } else {
                    [$timeRaw, $screen, $say] = ['', $cells[0], $cells[1]];
                }

                $timeRaw = trim(str_replace(['**', '`'], '', $timeRaw));
                $explicitStart = null;
                $explicitEnd = null;

                if (preg_match('/\A(\d{1,3})\s*(?:[–—-]\s*(\d{1,3}))?\s*s?\z/u', $timeRaw, $timeMatch)) {
                    $explicitStart = (int) $timeMatch[1];
                    $explicitEnd = isset($timeMatch[2]) && $timeMatch[2] !== '' ? (int) $timeMatch[2] : null;
                }

                $sayClean = $this->cleanSpokenText($say);
                $screenClean = trim($screen);

                $rawBlocks[] = [
                    'index' => count($rawBlocks) + 1,
                    'explicit_start' => $explicitStart,
                    'explicit_end' => $explicitEnd,
                    'say' => $sayClean,
                    'screen' => $screenClean,
                ];

                continue;
            }

            $notes[] = $line;
        }

        if ($rawBlocks === []) {
            $paragraphs = array_values(array_filter(array_map('trim', preg_split('/\R{2,}/u', $script) ?: []), fn (string $paragraph): bool => $paragraph !== ''));

            foreach ($paragraphs as $paragraph) {
                $rawBlocks[] = [
                    'index' => count($rawBlocks) + 1,
                    'explicit_start' => null,
                    'explicit_end' => null,
                    'say' => $this->cleanSpokenText(str_replace(["\r", "\n"], ' ', $paragraph)),
                    'screen' => '',
                ];
            }

            $notes = [];
        }

        $blocks = [];
        $cursor = 0;

        foreach ($rawBlocks as $raw) {
            $wordCount = $this->countWords($raw['say']);
            $estimatedDuration = max(2, (int) round($wordCount / 2.5));
            $start = $raw['explicit_start'];
            $end = $raw['explicit_end'];
            $estimated = false;

            if ($start === null) {
                $start = $cursor;
                $estimated = true;

                if ($end !== null && $end > $start) {
                    // Si el guion trae solo un tiempo final, se usa como referencia.
                    $estimated = true;
                } else {
                    $end = $start + $estimatedDuration;
                }
            } elseif ($end === null || $end <= $start) {
                $end = $start + $estimatedDuration;
                $estimated = true;
            }

            $duration = max(1, $end - $start);
            $cursor = $end;
            $shotType = $this->classifyShotType($raw['screen']);

            $blocks[] = [
                'index' => $raw['index'],
                'start' => $start,
                'end' => $end,
                'duration' => $duration,
                'duration_label' => $duration.' s',
                'time_label' => sprintf('%02d–%02d s', $start, $end),
                'estimated' => $estimated,
                'shot_type' => $shotType,
                'say' => $raw['say'],
                'say_html' => self::inline($raw['say']),
                'screen' => $raw['screen'],
                'screen_html' => self::inline($raw['screen']),
                'record' => $this->recordingCue($raw['screen'], $shotType),
                'resources' => $this->resourceLabels($raw['screen']),
            ];
        }

        $total = 0;

        foreach ($blocks as $block) {
            $total = max($total, $block['end']);
        }

        $wordCount = 0;
        $hasEstimated = false;

        foreach ($blocks as $block) {
            $wordCount += $this->countWords($block['say']);
            $hasEstimated = $hasEstimated || $block['estimated'];
        }

        $closingNotes = trim(implode("\n", $notes));

        return [
            'blocks' => $blocks,
            'total_duration' => $total,
            'total_duration_label' => $total > 0 ? $total.' s' : '',
            'has_estimated' => $hasEstimated,
            'closing_notes' => $closingNotes,
            'closing_html' => self::inline($closingNotes),
            'word_count' => $wordCount,
        ];
    }

    public static function inline(string $text): string
    {
        $escaped = e(trim($text));

        if ($escaped === '') {
            return '';
        }

        $escaped = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $escaped) ?? $escaped;

        return nl2br($escaped, false);
    }

    /**
     * @param  array<int, string>  $cells
     */
    private function isSeparatorRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (preg_match('/\A:?-{3,}:?\z/', trim($cell)) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, string>  $cells
     */
    private function isHeaderRow(array $cells): bool
    {
        $joined = mb_strtolower(implode(' ', array_map('trim', $cells)));

        if (str_contains($joined, 'lo que dices') || str_contains($joined, 'qué digo') || str_contains($joined, 'que dices')) {
            return true;
        }

        $first = mb_strtolower(trim($cells[0] ?? ''));
        $second = mb_strtolower(trim($cells[1] ?? ''));

        return in_array($first, ['tiempo', 'inicio', 'tramo'], true)
            && (str_contains($second, 'pantalla') || str_contains($second, 'visual'));
    }

    private function cleanSpokenText(string $text): string
    {
        $text = trim(str_replace(['**', '`'], '', $text));

        if (str_starts_with($text, '«') && str_ends_with($text, '»')) {
            $text = mb_substr($text, 1, -1);
        }

        return trim($text);
    }

    private function countWords(string $text): int
    {
        return (int) preg_match_all('/[\p{L}\p{N}]+/u', $text);
    }

    private function classifyShotType(string $screen): string
    {
        $text = mb_strtolower($screen);
        $camera = str_contains($text, 'cámara') || str_contains($text, 'camara') || str_contains($text, 'plano');
        $capture = str_contains($text, 'obs')
            || str_contains($text, 'terminal')
            || str_contains($text, 'software')
            || str_contains($text, 'interfaz')
            || str_contains($text, 'demo')
            || str_contains($text, 'modal')
            || str_contains($text, 'navegador')
            || str_contains($text, 'aplicación')
            || str_contains($text, 'aplicacion')
            || str_contains($text, 'pos ');

        if ($camera && $capture) {
            return 'Cámara + pantalla';
        }

        if ($camera) {
            return 'Cámara';
        }

        if ($capture) {
            return 'Pantalla';
        }

        if (str_contains($text, 'tarjeta') || str_contains($text, 'gráfico') || str_contains($text, 'gráfica') || str_contains($text, 'diagrama') || str_contains($text, 'texto')) {
            return 'Apoyo visual';
        }

        return 'Toma de apoyo';
    }

    private function recordingCue(string $screen, string $shotType): string
    {
        return match ($shotType) {
            'Cámara + pantalla' => 'Grabar plano de cámara y captura de pantalla en entorno demo.',
            'Cámara' => 'Grabar plano de cámara a la altura de los ojos.',
            'Pantalla' => 'Grabar captura de pantalla en entorno demo.',
            'Apoyo visual' => 'Preparar apoyo visual para edición.',
            default => 'Grabar según la indicación en pantalla.',
        };
    }

    /**
     * @return array<int, string>
     */
    private function resourceLabels(string $screen): array
    {
        $text = mb_strtolower($screen);
        $resources = [];

        if (str_contains($text, 'cámara') || str_contains($text, 'camara') || str_contains($text, 'plano')) {
            $resources[] = 'Cámara';
        }

        if (str_contains($text, 'obs')) {
            $resources[] = 'OBS';
        }

        if (str_contains($text, 'terminal')) {
            $resources[] = 'Terminal';
        }

        if (str_contains($text, 'tarjeta')) {
            $resources[] = 'Tarjeta gráfica';
        }

        if (str_contains($text, 'texto')) {
            $resources[] = 'Texto en pantalla';
        }

        if (str_contains($text, 'b-roll') || str_contains($text, 'broll')) {
            $resources[] = 'B-roll';
        }

        if (str_contains($text, 'demo') || str_contains($text, 'app') || str_contains($text, 'aplicación') || str_contains($text, 'aplicacion') || str_contains($text, 'software') || str_contains($text, 'interfaz') || str_contains($text, 'modal')) {
            $resources[] = 'Material en pantalla';
        }

        $resources = array_values(array_unique($resources));

        return $resources !== [] ? $resources : ['Apoyo visual'];
    }
}
