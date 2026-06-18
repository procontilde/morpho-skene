<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\VirtualData;
use App\Models\VirtualEntity;

/**
 * Builds the user-facing record key (`clave`).
 *
 *  - Numeric mode (default, every module): sequential per entity from 1001.
 *  - Syllabic mode (authorised workspaces, person modules): a short code built
 *    from the first syllable of each surname, e.g. "Martos Cervantes" →
 *    MARCER / CERMAR / MARCERVA / CERVAMAR. The user picks one.
 */
class ClaveGenerator
{
    private const NUMERIC_START = 1001;

    /** Next sequential numeric clave for an entity (max existing + 1, floor 1001). */
    public static function nextNumeric(VirtualEntity $entity): string
    {
        // DB-agnostic (sqlite in tests lacks REGEXP/CAST AS UNSIGNED): pull the
        // claves and reduce in PHP. Per-entity record counts stay modest.
        $max = VirtualData::where('virtual_entity_id', $entity->id)
            ->pluck('clave')
            ->filter(fn ($c) => $c !== null && ctype_digit((string) $c))
            ->map(fn ($c) => (int) $c)
            ->max() ?? 0;

        return (string) max(self::NUMERIC_START, $max + 1);
    }

    /**
     * Candidate syllabic codes from a surname string (split on whitespace).
     * Returns a de-duplicated, upper-cased list (max 6). Falls back gracefully
     * when there is only one surname.
     */
    public static function silabicOptions(string $apellidos): array
    {
        $parts = array_values(array_filter(
            preg_split('/\s+/u', trim($apellidos)) ?: [],
            fn ($p) => $p !== '',
        ));

        if (count($parts) === 0) {
            return [];
        }

        $s1 = $parts[0];
        $s2 = $parts[1] ?? $parts[0];

        $a = self::firstSyllable($s1);   // MAR
        $b = self::firstSyllable($s2);   // CER
        $A = self::prefix($s1, 5);       // MARTO
        $B = self::prefix($s2, 5);       // CERVA

        $options = [
            $a . $b,   // MARCER
            $b . $a,   // CERMAR
            $a . $B,   // MARCERVA
            $B . $a,   // CERVAMAR
            $A . $b,   // MARTOCER
            $b . $A,   // CERMARTO
        ];

        $clean = [];
        foreach ($options as $opt) {
            // Accent-free uppercase so the code survives sanitisation untouched.
            $up = mb_strtoupper(self::stripAccents(mb_strtolower($opt)));
            if ($up !== '' && ! in_array($up, $clean, true)) {
                $clean[] = $up;
            }
        }

        return array_slice($clean, 0, 6);
    }

    /** First syllable of a word (accent-stripped, lower-cased internals). */
    private static function firstSyllable(string $word): string
    {
        $w = self::stripAccents(mb_strtolower($word));
        $n = mb_strlen($w);
        if ($n === 0) {
            return '';
        }

        $isVowel = fn (string $c): bool => str_contains('aeiou', $c);
        $i = 0;

        // Onset consonants.
        while ($i < $n && ! $isVowel(mb_substr($w, $i, 1))) {
            $i++;
        }
        // Nucleus vowels.
        while ($i < $n && $isVowel(mb_substr($w, $i, 1))) {
            $i++;
        }
        // Coda: keep a consonant only when it is NOT the onset of the next
        // syllable (i.e. it is followed by another consonant, not a cluster).
        if ($i < $n && ! $isVowel(mb_substr($w, $i, 1))) {
            $next = mb_substr($w, $i + 1, 1);
            if ($next !== '' && ! $isVowel($next) && ! self::isCluster(mb_substr($w, $i, 1), $next)) {
                $i++;
            }
        }

        return mb_substr($word, 0, max(1, $i));
    }

    private static function prefix(string $word, int $len): string
    {
        return mb_substr($word, 0, min($len, mb_strlen($word)));
    }

    /** Inseparable Spanish consonant clusters (stay together as an onset). */
    private static function isCluster(string $a, string $b): bool
    {
        $clusters = ['pr', 'pl', 'br', 'bl', 'fr', 'fl', 'tr', 'dr', 'cr', 'cl', 'gr', 'gl', 'ch', 'll', 'rr'];

        return in_array(self::stripAccents($a) . self::stripAccents($b), $clusters, true);
    }

    private static function stripAccents(string $s): string
    {
        return strtr($s, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u',
            'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u', 'ñ' => 'n',
        ]);
    }
}
