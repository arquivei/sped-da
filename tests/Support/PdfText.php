<?php

namespace NFePHP\DA\Tests\Support;

/**
 * Extrai, na ordem de desenho, os textos de um PDF gerado pelo FPDF (streams FlateDecode).
 */
final class PdfText
{
    /**
     * @return string[]
     */
    public static function strings(string $pdf): array
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
        $textos = [];
        foreach ($streams[1] as $stream) {
            $conteudo = @gzuncompress($stream);
            if ($conteudo === false) {
                continue;
            }
            preg_match_all('/\(((?:[^()\\\\]|\\\\.)*)\) Tj/s', $conteudo, $tjs);
            foreach ($tjs[1] as $texto) {
                $texto = strtr($texto, ['\\(' => '(', '\\)' => ')', '\\\\' => '\\']);
                $texto = mb_convert_encoding($texto, 'UTF-8', 'ISO-8859-1');
                if (strpos($texto, 'Impresso em') === 0) {
                    continue;
                }
                $textos[] = $texto;
            }
        }
        return $textos;
    }
}
