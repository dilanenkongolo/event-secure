<?php

namespace App\Support;

use Closure;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export CSV pour tableurs (Excel en français : séparateur « ; », virgule décimale, BOM UTF-8).
 *
 * Protection contre l'injection de formules (CSV injection, OWASP) : toute cellule texte qui commence
 * par =, +, -, @, une tabulation ou un retour chariot est préfixée d'une apostrophe, pour que le tableur
 * l'affiche comme du texte au lieu de l'évaluer (ex. un nom de participant « =HYPERLINK(...) »).
 */
final class Csv
{
    private const DANGEROUS_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    public static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value; // nombres produits par l'application : jamais de formule
        }

        $text = (string) $value;

        return $text !== '' && in_array($text[0], self::DANGEROUS_PREFIXES, true) ? "'".$text : $text;
    }

    /** Montant en unités mineures → « 4000,00 ». */
    public static function amount(int $minor): string
    {
        return number_format($minor / 100, 2, ',', '');
    }

    /**
     * @param  list<string>  $header
     * @param  Closure(Closure(array<int, mixed>): void): void  $rows  reçoit la fonction d'écriture d'une ligne
     */
    public static function download(string $filename, array $header, Closure $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $write = function (array $row) use ($out) {
                fputcsv($out, array_map(self::cell(...), $row), ';', '"', '');
            };
            $write($header);
            $rows($write);
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
