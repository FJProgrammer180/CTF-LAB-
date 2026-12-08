<?php

declare(strict_types=1);

namespace CyberLab\Support;

/**
 * Pemecah berkas skrip SQL menjadi pernyataan terpisah.
 *
 * Pemecahan naif dengan explode(';') merusak isi fungsi PL/pgSQL ($$ ... $$)
 * dan string yang memuat titik koma, sehingga skema Postgres tidak bisa
 * diimpor. Kelas ini memecah dengan menghormati:
 *   - string kutip tunggal ('...' dan '' sebagai escape)
 *   - identifier kutip ganda ("...") dan backtick (`...`)
 *   - komentar baris (-- ... , # ...) dan blok (/* ... * /)
 *   - blok dolar ($$ ... $$ atau $tag$ ... $tag$)
 *
 * Dipakai test suite untuk mengimpor database/schema.sql dan
 * database/schema.pgsql.sql ke database yang baru dibuat.
 */
final class SqlScript
{
    /**
     * @return list<string> pernyataan SQL tanpa komentar tepi, tanpa ';'
     */
    public static function split(string $script): array
    {
        $statements = [];
        $buffer     = '';
        $length     = strlen($script);
        $inSingle   = false;
        $inDouble   = false;
        $inBacktick = false;
        $inLine     = false;
        $inBlock    = false;
        $dollarTag  = null;

        for ($i = 0; $i < $length; $i++) {
            $char = $script[$i];
            $next = $i + 1 < $length ? $script[$i + 1] : '';

            if ($inLine) {
                if ($char === "\n") {
                    $inLine  = false;
                    $buffer .= $char;
                }

                continue;
            }

            if ($inBlock) {
                if ($char === '*' && $next === '/') {
                    $inBlock = false;
                    $i++;
                }

                continue;
            }

            if ($dollarTag !== null) {
                if ($char === '$' && substr($script, $i, strlen($dollarTag)) === $dollarTag) {
                    $buffer .= $dollarTag;
                    $i      += strlen($dollarTag) - 1;
                    $dollarTag = null;

                    continue;
                }

                $buffer .= $char;

                continue;
            }

            if ($inSingle) {
                $buffer .= $char;

                if ($char === "'") {
                    if ($next === "'") {
                        $buffer .= $next;
                        $i++;
                    } else {
                        $inSingle = false;
                    }
                }

                continue;
            }

            if ($inDouble || $inBacktick) {
                $buffer .= $char;

                if ($inDouble && $char === '"') {
                    $inDouble = false;
                } elseif ($inBacktick && $char === '`') {
                    $inBacktick = false;
                }

                continue;
            }

            // Di luar string/komentar.
            if ($char === '-' && $next === '-') {
                $inLine = true;
                $i++;

                continue;
            }

            if ($char === '#') {
                $inLine = true;

                continue;
            }

            if ($char === '/' && $next === '*') {
                $inBlock = true;
                $i++;

                continue;
            }

            if ($char === "'") {
                $inSingle = true;
                $buffer  .= $char;

                continue;
            }

            if ($char === '"') {
                $inDouble = true;
                $buffer  .= $char;

                continue;
            }

            if ($char === '`') {
                $inBacktick = true;
                $buffer    .= $char;

                continue;
            }

            if ($char === '$') {
                $tag = self::dollarTagAt($script, $i);

                if ($tag !== null) {
                    $dollarTag = $tag;
                    $buffer   .= $tag;
                    $i        += strlen($tag) - 1;

                    continue;
                }
            }

            if ($char === ';') {
                $statement = trim($buffer);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';

                continue;
            }

            $buffer .= $char;
        }

        $tail = trim($buffer);
        if ($tail !== '') {
            $statements[] = $tail;
        }

        return $statements;
    }

    /**
     * Mengembalikan tag dolar (mis. "$$" atau "$body$") bila dimulai di posisi
     * tertentu, atau null bila bukan pembuka blok dolar.
     */
    private static function dollarTagAt(string $script, int $offset): ?string
    {
        if (!preg_match('/\G\$[A-Za-z0-9_]*\$/', $script, $matches, 0, $offset)) {
            return null;
        }

        return $matches[0];
    }
}
