<?php

namespace NFePHP\DA\Tests\NFe;

use NFePHP\DA\Tests\Support\DanfeExposta;
use NFePHP\DA\Tests\Support\DanfeTestCase;
use NFePHP\DA\Tests\Support\PdfText;

class DanfeRtcTest extends DanfeTestCase
{
    /**
     * @param string[] $strings
     */
    private function depoisDe(array $strings, string $rotulo): string
    {
        $i = array_search($rotulo, $strings, true);
        $this->assertNotFalse($i, 'Rotulo nao encontrado: ' . $rotulo);
        return $strings[$i + 1];
    }

    public function testValorTotalDaNotaMostraVNFTot(): void
    {
        $this->assertSame('1.040,00', $this->depoisDe($this->render('nfe_rtc_2027.xml'), 'V. TOTAL DA NOTA'));
    }

    /**
     * @return string[]
     */
    private function renderSemVNFTot(string $fixture, string $vNFTot): array
    {
        $xml = file_get_contents(self::FIXTURES . $fixture);
        $semVNFTot = str_replace('<vNFTot>' . $vNFTot . '</vNFTot>', '', $xml);
        $this->assertNotSame($xml, $semVNFTot, 'vNFTot nao encontrado em ' . $fixture);
        return PdfText::strings($this->renderPdf($semVNFTot));
    }

    public function testValorTotalDaNotaSemVNFTotSomaOsTributosIncluidosNosItens(): void
    {
        // NT 2026.010 4.11: sem vNFTot, o valor final cobrado; vNF 1030 + IBS 1 + CBS 9
        $strings = $this->renderSemVNFTot('nfe_rtc_2027.xml', '1040.00');
        $this->assertSame('1.040,00', $this->depoisDe($strings, 'V. TOTAL DA NOTA'));
    }

    public function testValorTotalDaNotaSemVNFTotSomaSoOsItensComTributos(): void
    {
        // item 1 inclui IBS/CBS (10,00) no vItem; item 2 nao, e seus 0,50 nao entram
        $strings = $this->renderSemVNFTot('nfe_rtc_2027_misto.xml', '1090.00');
        $this->assertSame('1.090,00', $this->depoisDe($strings, 'V. TOTAL DA NOTA'));
    }

    public function testValorTotalDaNotaSemVNFTotNemTributosNosItensMostraVNF(): void
    {
        $this->assertSame('3.000,00', $this->depoisDe($this->render('nfe_rtc_is.xml'), 'V. TOTAL DA NOTA'));
    }

    /**
     * @param string[] $strings
     */
    private function canhoto(array $strings): string
    {
        $texto = preg_replace('/\s+/', ' ', implode(' ', $strings));
        $encontrou = preg_match('/VALOR TOTAL: R\$ ([\d.,]+)/u', $texto, $m);
        $this->assertSame(1, $encontrou, 'Valor do canhoto nao encontrado');
        return $m[1];
    }

    public function testCanhotoMostraOMesmoValorTotalDaNota(): void
    {
        // NT 2026.010 4.11: o valor final perante o adquirente nao pode divergir dentro do DANFE
        foreach (['P', 'L'] as $orientacao) {
            $this->assertSame('1.040,00', $this->canhoto($this->render('nfe_rtc_2027.xml', $orientacao)), $orientacao);
        }
    }

    public function testCanhotoSemVNFTotSomaOsTributosIncluidosNosItens(): void
    {
        $this->assertSame('1.040,00', $this->canhoto($this->renderSemVNFTot('nfe_rtc_2027.xml', '1040.00')));
    }

    public function testCanhotoSemTributosNosItensMostraVNF(): void
    {
        $this->assertSame('3.000,00', $this->canhoto($this->render('nfe_rtc_is.xml')));
    }

    public function testItemComTributosMostraValorComercial(): void
    {
        $strings = $this->render('nfe_rtc_2027.xml');
        $this->assertContains('10,1000', $strings);
        $this->assertContains('1.010,00', $strings);
        $this->assertNotContains('10,0000', $strings);
    }

    public function testVTotalProdutosSomaOsItensImpressos(): void
    {
        $strings = $this->render('nfe_rtc_2027_misto.xml');
        $this->assertSame('1.060,00', $this->depoisDe($strings, 'V. TOTAL PRODUTOS'));
        $this->assertContains('5,0000', $strings);
        $this->assertContains('50,00', $strings);
    }

    public function testCabecalhoComTributosQuandoTodosOsItensSomam(): void
    {
        foreach (['P', 'L'] as $orientacao) {
            $strings = $this->render('nfe_rtc_2027.xml', $orientacao);
            $this->assertContains('VLR UNIT', $strings, $orientacao);
            $this->assertContains('COM TRIBUTOS', $strings, $orientacao);
            $this->assertNotContains('VLR UNIT COM TRIBUTOS', $strings, $orientacao);
        }
    }

    public function testCabecalhoSimplesQuandoAlgumItemNaoSoma(): void
    {
        $strings = $this->render('nfe_rtc_2027_misto.xml');
        $this->assertContains('VLR UNIT', $strings);
        $this->assertNotContains('COM TRIBUTOS', $strings);
    }

    public function testCabecalhoComTributosEmTodasAsPaginas(): void
    {
        $strings = $this->render('nfe_rtc_2027_paginas.xml');
        $contagem = array_count_values($strings);
        $this->assertGreaterThanOrEqual(2, $contagem['VLR TOTAL']);
        $this->assertSame($contagem['VLR TOTAL'], $contagem['COM TRIBUTOS'] ?? 0);
    }

    public function testMonofasicoAdRemSemPercentual(): void
    {
        $strings = $this->render('nfe_rtc_mono.xml');
        foreach (['IBS/CBS MONO', '1.000,0000', 'R$ 1,2345', 'R$ 0,9876', 'IBS RETEN', 'R$ 0,5000'] as $texto) {
            $this->assertContains($texto, $strings);
        }
        foreach ($strings as $texto) {
            if (strpos($texto, 'R$') !== false) {
                $this->assertStringEndsNotWith('%', $texto);
            }
        }
    }

    public function testMonofasicoSoRetidoNaoImprimeLinhasVazias(): void
    {
        $danfe = new DanfeExposta(file_get_contents(self::FIXTURES . 'nfe_rtc_mono.xml'));
        $linhas = $danfe->linhas($danfe->item(3));
        $this->assertSame([['ICMS', '2.000,00']], $linhas['bases']);
        $this->assertCount(1, $linhas['aliquotas']);
        $this->assertSame([['ICMS', '12,00%'], null], $linhas['aliquotas'][0]);
    }

    public function testMonofasicoAdRemNasLinhasDoItem(): void
    {
        $danfe = new DanfeExposta(file_get_contents(self::FIXTURES . 'nfe_rtc_mono.xml'));
        $linhas = $danfe->linhas($danfe->item(1));
        $this->assertSame(
            [['ICMS', '2.000,00'], ['IBS/CBS MONO', '1.000,0000'], ['MONO RETEN', '500,0000']],
            $linhas['bases']
        );
        // rótulos do monofásico só na metade esquerda: na direita não cabem com o valor
        $this->assertSame([
            [['ICMS', '12,00%'], null],
            [['IBS MONO', 'R$ 1,2345'], null],
            [['CBS MONO', 'R$ 0,9876'], null],
            [['IBS RETEN', 'R$ 0,5000'], null],
            [['CBS RETEN', 'R$ 0,4000'], null],
        ], $linhas['aliquotas']);
    }

    public function testIsMistoMostraDuasBasesEDuasAliquotas(): void
    {
        $strings = $this->render('nfe_rtc_is.xml');
        foreach (['1.000,0000 L', 'R$ 2,5000/L', '10,00%', '2.600,00'] as $texto) {
            $this->assertContains($texto, $strings);
        }
    }

    public function testIsSoAdRemNaoImprimeAdValoremZerado(): void
    {
        $danfe = new DanfeExposta(file_get_contents(self::FIXTURES . 'nfe_rtc_is.xml'));
        $linhas = $danfe->linhas($danfe->item(2));
        $this->assertContains(['IS', '1.000,0000 L'], $linhas['bases']);
        $this->assertNotContains(['IS', '0,00'], $linhas['bases']);
        $aliquotas = array_merge(...$linhas['aliquotas']);
        $this->assertContains(['IS', 'R$ 2,5000/L'], $aliquotas);
        $this->assertNotContains(['IS', '0,00%'], $aliquotas);
        $this->assertContains(['IS', '2.500,00'], array_merge(...$linhas['valores']));
    }

    public function testAlturaComportaAsLinhasNovas(): void
    {
        foreach (['P', 'L'] as $orientacao) {
            foreach (['nfe_rtc_is.xml', 'nfe_rtc_mono.xml'] as $fixture) {
                $danfe = new DanfeExposta(file_get_contents(self::FIXTURES . $fixture));
                $danfe->monta('', $orientacao, 'A4');
                for ($n = 1; $n <= 3; $n++) {
                    $linhas = $danfe->linhas($danfe->item($n));
                    $quantidade = max(count($linhas['bases']), count($linhas['aliquotas']));
                    $minimo = $quantidade * (6 * 25.4 / 72 + 0.5);
                    $this->assertGreaterThanOrEqual(
                        round($minimo, 2) - 0.01,
                        $danfe->altura($danfe->item($n), $danfe->larguraItens()),
                        "$fixture item $n ($orientacao)"
                    );
                }
            }
        }
    }

    public function testVTotalProdutosIgnoraItemQueNaoCompoeOTotal(): void
    {
        // indTot = 0: o item não entra no valor total da nota (ICMSTot/vProd)
        $xml = strtr(
            file_get_contents(self::FIXTURES . 'nfe_rtc_2027_misto.xml'),
            ['<vUnTrib>5.00</vUnTrib><indTot>1</indTot>' => '<vUnTrib>5.00</vUnTrib><indTot>0</indTot>']
        );
        $strings = PdfText::strings($this->renderPdf($xml));
        $this->assertSame('1.010,00', $this->depoisDe($strings, 'V. TOTAL PRODUTOS'));
    }
}
