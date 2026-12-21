<?php

namespace NFePHP\DA\Tests\NFe;

use DOMDocument;
use DOMElement;
use NFePHP\DA\NFe\ReformaTributaria;
use PHPUnit\Framework\TestCase;

class ReformaTributariaTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures/xml/rtc/';

    private function dom(string $fixture, array $troca = []): DOMDocument
    {
        $xml = strtr(file_get_contents(self::FIXTURES . $fixture), $troca);
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        return $dom;
    }

    private function rtc(string $fixture, array $troca = []): ReformaTributaria
    {
        return new ReformaTributaria($this->dom($fixture, $troca));
    }

    private function det(DOMDocument $dom, int $n): DOMElement
    {
        return $dom->getElementsByTagName('det')->item($n - 1);
    }

    public function testValorTotalNotaLeVNFTot(): void
    {
        $this->assertSame('1040.00', $this->rtc('nfe_rtc_2027.xml')->valorTotalNota());
    }

    public function testValorTotalNotaSemVNFTotEhNull(): void
    {
        $this->assertNull($this->rtc('nfe_sem_rtc.xml')->valorTotalNota());
    }

    private const ICMS00_2027 = '<ICMS><ICMS00><orig>0</orig><CST>00</CST><modBC>3</modBC><vBC>1030.00</vBC>'
        . '<pICMS>12.0000</pICMS><vICMS>123.60</vICMS></ICMS00></ICMS>';

    private function valores(string $fixture, int $item, array $troca = []): array
    {
        $dom = $this->dom($fixture, $troca);
        return (new ReformaTributaria($dom))->valoresComerciais($this->det($dom, $item));
    }

    private function assertValores(float $vUnCom, float $vProd, bool $comTributos, array $valores): void
    {
        $this->assertEqualsWithDelta($vUnCom, $valores['vUnCom'], 0.00001);
        $this->assertEqualsWithDelta($vProd, $valores['vProd'], 0.00001);
        $this->assertSame($comTributos, $valores['comTributos']);
    }

    public function testItem2027SomaTributos(): void
    {
        $this->assertValores(10.10, 1010.00, true, $this->valores('nfe_rtc_2027.xml', 1));
    }

    public function testItem2026MantemValoresDoXml(): void
    {
        $this->assertValores(44.99, 5398.80, false, $this->valores('nfe_rtc_2026.xml', 1));
    }

    public function testSemVItemMantemValoresDoXml(): void
    {
        $valores = $this->valores('nfe_rtc_2027.xml', 1, ['<vItem>1040.00</vItem>' => '']);
        $this->assertValores(10.00, 1000.00, false, $valores);
    }

    public function testToleranciaDeUmCentavo(): void
    {
        $this->assertTrue(
            $this->valores('nfe_rtc_2027.xml', 1, ['<vItem>1040.00</vItem>' => '<vItem>1040.01</vItem>'])['comTributos']
        );
        $this->assertFalse(
            $this->valores('nfe_rtc_2027.xml', 1, ['<vItem>1040.00</vItem>' => '<vItem>1040.02</vItem>'])['comTributos']
        );
    }

    public function testDesoneracaoDeduzidaEntraNaComparacao(): void
    {
        $icms20 = '<ICMS><ICMS20><orig>0</orig><CST>20</CST><modBC>3</modBC><pRedBC>10.0000</pRedBC>'
            . '<vBC>927.00</vBC><pICMS>12.0000</pICMS><vICMS>111.24</vICMS><vICMSDeson>30.00</vICMSDeson>'
            . '<motDesICMS>9</motDesICMS><indDeduzDeson>1</indDeduzDeson></ICMS20></ICMS>';
        $valores = $this->valores('nfe_rtc_2027.xml', 1, [
            self::ICMS00_2027 => $icms20,
            '<vItem>1040.00</vItem>' => '<vItem>1010.00</vItem>',
        ]);
        $this->assertValores(10.10, 1010.00, true, $valores);
    }

    public function testQComZeroNaoDivide(): void
    {
        $valores = $this->valores('nfe_rtc_2027.xml', 1, ['<qCom>100.0000</qCom>' => '<qCom>0.0000</qCom>']);
        $this->assertValores(10.00, 1010.00, true, $valores);
    }

    private function tributos(string $fixture, int $item): array
    {
        $dom = $this->dom($fixture);
        return (new ReformaTributaria($dom))->tributosItem($this->det($dom, $item));
    }

    public function testMonofasicoAdRem(): void
    {
        $t = $this->tributos('nfe_rtc_mono.xml', 1);
        $this->assertSame('1.000,0000', $t['IBS/CBS MONO']['base']);
        $this->assertSame(['base' => null, 'aliquota' => 'R$ 1,2345', 'valor' => '1.234,50'], $t['IBS MONO']);
        $this->assertSame(['base' => null, 'aliquota' => 'R$ 0,9876', 'valor' => '987,60'], $t['CBS MONO']);
        $this->assertSame('500,0000', $t['MONO RETEN']['base']);
        $this->assertSame(['base' => null, 'aliquota' => 'R$ 0,5000', 'valor' => '250,00'], $t['IBS RETEN']);
        $this->assertSame(['base' => null, 'aliquota' => 'R$ 0,4000', 'valor' => '200,00'], $t['CBS RETEN']);
    }

    public function testMonofasicoAdValorem(): void
    {
        $t = $this->tributos('nfe_rtc_mono.xml', 2);
        $this->assertSame('2.000,00', $t['IBS/CBS MONO']['base']);
        $this->assertSame(['base' => null, 'aliquota' => '0,10%', 'valor' => '2,00'], $t['IBS UF']);
        $this->assertSame(['base' => null, 'aliquota' => '0,00%', 'valor' => '0,00'], $t['IBS MUN']);
        $this->assertSame(['base' => null, 'aliquota' => '0,90%', 'valor' => '18,00'], $t['CBS']);
        $this->assertNull($t['IBS MONO']);
        $this->assertNull($t['CBS MONO']);
        $this->assertNull($t['MONO RETEN']);
    }

    public function testMonofasicoSoRetidoNaoTemBaseNemAliquota(): void
    {
        $t = $this->tributos('nfe_rtc_mono.xml', 3);
        $chaves = ['IBS/CBS MONO', 'IBS MONO', 'CBS MONO', 'MONO RETEN', 'IBS RETEN', 'CBS RETEN', 'CBS', 'IBS UF'];
        foreach ($chaves as $chave) {
            $this->assertNull($t[$chave], $chave);
        }
    }

    public function testSemMonofasicoAsChavesNovasSaoNull(): void
    {
        $t = $this->tributos('nfe_rtc_2026.xml', 1);
        foreach (['IBS/CBS MONO', 'IBS MONO', 'CBS MONO', 'MONO RETEN', 'IBS RETEN', 'CBS RETEN'] as $chave) {
            $this->assertArrayHasKey($chave, $t);
            $this->assertNull($t[$chave], $chave);
        }
    }

    public function testIsSoAdRem(): void
    {
        $t = $this->tributos('nfe_rtc_is.xml', 2);
        $this->assertSame(['base' => null, 'aliquota' => null, 'valor' => '2.500,00'], $t['IS']);
        $this->assertSame(['base' => '1.000,0000 L', 'aliquota' => 'R$ 2,5000/L', 'valor' => null], $t['IS AD REM']);
    }

    public function testIsMisto(): void
    {
        $t = $this->tributos('nfe_rtc_is.xml', 3);
        $this->assertSame(['base' => '1.000,00', 'aliquota' => '10,00%', 'valor' => '2.600,00'], $t['IS']);
        $this->assertSame('R$ 2,5000/L', $t['IS AD REM']['aliquota']);
    }

    public function testIsAdValoremSemAdRem(): void
    {
        $t = $this->tributos('nfe_rtc_is.xml', 1);
        $this->assertSame('10,00%', $t['IS']['aliquota']);
        $this->assertNull($t['IS AD REM']);
    }

    public function testItemComTributosDeUmCentavoQueBateSemTributosNaoSoma(): void
    {
        // 2026 (NT 2026.008 VB01-10, Exceção 1): vItem sem tributos; com T = 0,01 as duas leituras cabem
        $valores = $this->valores('nfe_rtc_2027.xml', 1, [
            '<vIBSUF>1.00</vIBSUF>' => '<vIBSUF>0.00</vIBSUF>',
            '<vIBS>1.00</vIBS>' => '<vIBS>0.00</vIBS>',
            '<vCBS>9.00</vCBS>' => '<vCBS>0.01</vCBS>',
            '<vItem>1040.00</vItem>' => '<vItem>1030.00</vItem>',
        ]);
        $this->assertValores(10.00, 1000.00, false, $valores);
    }

    public function testFaturamentoDiretoDeVeiculoNaoSomaIcmsSt(): void
    {
        // NT 2026.008 VB01-20: com tpOp = 2, vItem não soma vICMSST, vICMSMonoReten, vFCPST, vIPIDevol nem monofásico
        $icms10 = '<ICMS><ICMS10><orig>0</orig><CST>10</CST><modBC>3</modBC><vBC>1030.00</vBC>'
            . '<pICMS>12.0000</pICMS><vICMS>123.60</vICMS><modBCST>4</modBCST><vBCST>1200.00</vBCST>'
            . '<pICMSST>12.0000</pICMSST><vICMSST>20.40</vICMSST></ICMS10></ICMS>';
        $troca = [self::ICMS00_2027 => $icms10];
        $tpOp2 = $troca + ['<indTot>1</indTot>' => '<indTot>1</indTot><veicProd><tpOp>2</tpOp></veicProd>'];
        $this->assertValores(10.10, 1010.00, true, $this->valores('nfe_rtc_2027.xml', 1, $tpOp2));
        $tpOp1 = $troca + ['<indTot>1</indTot>' => '<indTot>1</indTot><veicProd><tpOp>1</tpOp></veicProd>'];
        $this->assertFalse($this->valores('nfe_rtc_2027.xml', 1, $tpOp1)['comTributos']);
    }
}
