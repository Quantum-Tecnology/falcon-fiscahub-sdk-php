<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration;

/**
 * Texto que vai para a nota.
 *
 * O leiaute da NFS-e recusa o XML INTEIRO por um caractere fora do Latin-1: um
 * travessão ou um emoji na descrição derruba a emissão.
 */
final class FiscalText
{
    public static function clean(string $text): string
    {
        $text = strtr($text, [
            '—'  => '-', '–' => '-', '‒' => '-', '−' => '-',
            '“'  => '"', '”' => '"', '„' => '"', '‘' => "'", '’' => "'", '‚' => "'",
            '…'  => '...', "\u{00A0}" => ' ',
            "\n" => ' ', "\r" => ' ', "\t" => ' ',
        ]);

        // preg_replace devolve null se o texto não for UTF-8 válido.
        $text = (string) preg_replace('/[^\x{0020}-\x{007E}\x{00A1}-\x{00FF}]/u', '', $text);

        return trim((string) preg_replace('/\s{2,}/u', ' ', $text));
    }
}
