<?php

namespace NFePHP\DA\NFe;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Le do XML da NF-e os valores da Reforma Tributaria (IBS, CBS e IS) impressos
 * no DANFE, ja formatados, conforme a NT 2026.010.
 *
 * Todo acesso e por caminho relativo ao grupo: pAliqEfet existe em gIBSUF,
 * gIBSMun e gCBS, e vBC existe em ICMS e em gIBSCBS.
 */
final class ReformaTributaria
{
    private const CRT = [
        '1' => 'SIMPLES NACIONAL',
        '2' => 'SIMPLES NACIONAL - EXCESSO DE SUBLIMITE',
        '3' => 'REGIME NORMAL',
        '4' => 'SIMPLES NACIONAL - MEI',
    ];

    private const MONOFASICOS = ['vIBSMono', 'vCBSMono', 'vIBSMonoReten', 'vCBSMonoReten'];

    /** Diferenca aceita entre vItem e a composicao comercial do item (NT 2026.008). */
    private const TOLERANCIA_VITEM = 0.01;

    /** @var DOMXPath */
    private $xpath;
    /** @var DOMNode|null */
    private $ibscbsTot;
    /** @var DOMNode|null */
    private $isTot;
    /** @var DOMNode|null */
    private $emit;
    /** @var DOMNode|null */
    private $total;

    public function __construct(DOMDocument $dom)
    {
        $this->xpath = new DOMXPath($dom);
        $infNFe = $this->first('//*[local-name()="infNFe"]');
        $this->total = $this->node('total', $infNFe);
        $this->ibscbsTot = $this->node('IBSCBSTot', $this->total);
        $this->isTot = $this->node('ISTot', $this->total);
        $this->emit = $this->node('emit', $infNFe);
    }

    public function possuiGrupos(): bool
    {
        return $this->ibscbsTot !== null || $this->isTot !== null;
    }

    public function totais(): array
    {
        $totais = [
            'vCBS' => $this->money($this->value('gCBS/vCBS', $this->ibscbsTot)),
            'vIBSUF' => $this->money($this->value('gIBS/gIBSUF/vIBSUF', $this->ibscbsTot)),
            'vIBSMun' => $this->money($this->value('gIBS/gIBSMun/vIBSMun', $this->ibscbsTot)),
            'vIS' => $this->money($this->value('vIS', $this->isTot)),
        ];
        foreach (self::MONOFASICOS as $tag) {
            $totais[$tag] = $this->money($this->value('gMono/' . $tag, $this->ibscbsTot));
        }
        return $totais;
    }

    /** NT 2026.010 4.11: VALOR TOTAL DA NOTA vem de vNFTot (W60), quando informado. */
    public function valorTotalNota(): ?string
    {
        return $this->value('vNFTot', $this->total);
    }

    /**
     * Valores comerciais do item (NT 2026.010 4.4 e 4.9, opcao B): quando vItem ja inclui IBS, CBS e IS,
     * VLR TOTAL = vProd + tributos e VLR UNIT = VLR TOTAL / qCom; nos outros casos, vUnCom e vProd do XML.
     *
     * @return array{vUnCom: float, vProd: float, comTributos: bool}
     */
    public function valoresComerciais(DOMElement $det): array
    {
        $prod = $this->node('prod', $det);
        $vProd = $this->numero('vProd', $prod);
        $vUnCom = $this->numero('vUnCom', $prod);
        $vItem = $this->value('vItem', $det);
        $tributos = $this->tributosDoValorItem($det);
        $composicao = $this->composicaoComercial($det);
        // se vItem tambem bate sem os tributos (T <= 0,01), vale a leitura de 2026: sem tributos
        $comTributos = $vItem !== null && $tributos > 0
            && $this->bateComVItem((float) $vItem, $composicao + $tributos)
            && !$this->bateComVItem((float) $vItem, $composicao);
        if (!$comTributos) {
            return ['vUnCom' => $vUnCom, 'vProd' => $vProd, 'comTributos' => false, 'tributos' => 0.0];
        }
        $total = $vProd + $tributos;
        $qCom = $this->numero('qCom', $prod);
        return [
            'vUnCom' => $qCom > 0 ? $total / $qCom : $vUnCom,
            'vProd' => $total,
            'comTributos' => true,
            'tributos' => $tributos,
        ];
    }

    public function exibeMonofasicos(): bool
    {
        foreach (self::MONOFASICOS as $tag) {
            if ((float) $this->value('gMono/' . $tag, $this->ibscbsTot) > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Tributos do item para o quadro de produtos (NT 2026.010 4.3), ja formatados.
     * Cada tributo e null quando o grupo nao existe no XML; cada campo e null quando a tag nao existe.
     */
    public function tributosItem(DOMElement $det): array
    {
        $imposto = $this->node('imposto', $det);
        $icms = $this->primeiroFilho($this->node('ICMS', $imposto));
        $ibscbs = $this->node('IBSCBS', $imposto);
        $gIBSCBS = $this->node('gIBSCBS', $ibscbs);
        $mono = $this->monofasico($this->node('gIBSCBSMono', $ibscbs));
        return [
            'cClassTrib' => $this->value('cClassTrib', $ibscbs),
            'situacaoIcms' => $this->situacaoIcms($icms),
            'ICMS' => $this->tributo($icms, 'vBC', 'pICMS', 'vICMS'),
            'IBS/CBS' => $this->tributo($gIBSCBS, 'vBC', null, null),
            'CBS' => $this->tributoIbsCbs($this->node('gCBS', $gIBSCBS), 'pCBS', 'vCBS') ?? $mono['CBS'],
            'IBS UF' => $this->tributoIbsCbs($this->node('gIBSUF', $gIBSCBS), 'pIBSUF', 'vIBSUF') ?? $mono['IBS UF'],
            'IBS MUN' => $this->tributoIbsCbs($this->node('gIBSMun', $gIBSCBS), 'pIBSMun', 'vIBSMun')
                ?? $mono['IBS MUN'],
            'IS' => $this->impostoSeletivo($this->node('IS', $imposto)),
            'IS AD REM' => $this->impostoSeletivoAdRem($this->node('IS', $imposto)),
            'IPI' => $this->tributo($this->node('IPI/IPITrib', $imposto), 'vBC', 'pIPI', 'vIPI'),
            'IBS/CBS MONO' => $mono['IBS/CBS MONO'],
            'IBS MONO' => $mono['IBS MONO'],
            'CBS MONO' => $mono['CBS MONO'],
            'MONO RETEN' => $mono['MONO RETEN'],
            'IBS RETEN' => $mono['IBS RETEN'],
            'CBS RETEN' => $mono['CBS RETEN'],
        ];
    }

    /**
     * Monofasico do item (NT 2026.010 4.5): Ad Rem em R$ por unidade, Ad Valorem em percentual.
     * gMonoRet e gpBioDiferenca nao tem aliquota e nao geram linha; o valor ja esta em vTot*MonoItem.
     */
    private function monofasico(?DOMNode $mono): array
    {
        $ibsAdRem = $this->node('gIBSMonoAdRem', $mono);
        $cbsAdRem = $this->node('gCBSMonoAdRem', $mono);
        $ibsAdValorem = $this->node('gIBSMonoAdValorem', $mono);
        $cbsAdValorem = $this->node('gCBSMonoAdValorem', $mono);
        $padrao = [
            'ibsAdRem' => $this->node('gMonoPadrao', $ibsAdRem),
            'cbsAdRem' => $this->node('gMonoPadrao', $cbsAdRem),
            'ibsAdValorem' => $this->node('gMonoPadrao', $ibsAdValorem),
            'cbsAdValorem' => $this->node('gMonoPadrao', $cbsAdValorem),
        ];
        $reten = [
            'ibsAdRem' => $this->node('gMonoReten', $ibsAdRem),
            'cbsAdRem' => $this->node('gMonoReten', $cbsAdRem),
            'ibsAdValorem' => $this->node('gMonoReten', $ibsAdValorem),
            'cbsAdValorem' => $this->node('gMonoReten', $cbsAdValorem),
        ];
        return [
            'IBS/CBS MONO' => $this->baseMonofasico($padrao, 'qBCMono', 'vBCMono'),
            'IBS MONO' => $this->tributoAdRem($padrao['ibsAdRem'], 'adRemIBS', 'vIBSMono'),
            'CBS MONO' => $this->tributoAdRem($padrao['cbsAdRem'], 'adRemCBS', 'vCBSMono'),
            'IBS UF' => $this->tributoIbsCbs($padrao['ibsAdValorem'], 'pAliqMonoUF', 'vIBSMonoUF'),
            'IBS MUN' => $this->tributoIbsCbs($padrao['ibsAdValorem'], 'pAliqMonoMun', 'vIBSMonoMun'),
            'CBS' => $this->tributoIbsCbs($padrao['cbsAdValorem'], 'pAliqMonoCBS', 'vCBSMono'),
            'MONO RETEN' => $this->baseMonofasico($reten, 'qBCMonoReten', 'vBCMonoReten'),
            'IBS RETEN' => $this->tributoAdRem($reten['ibsAdRem'], 'adRemIBSReten', 'vIBSMonoReten')
                ?? $this->tributoIbsCbs($reten['ibsAdValorem'], 'pAliqMonoReten', 'vIBSMonoReten'),
            'CBS RETEN' => $this->tributoAdRem($reten['cbsAdRem'], 'adRemCBSReten', 'vCBSMonoReten')
                ?? $this->tributoIbsCbs($reten['cbsAdValorem'], 'pAliqMonoReten', 'vCBSMonoReten'),
        ];
    }

    /**
     * IS Ad Valorem (NT 2026.010 4.6). So Ad Rem (adRemIS com vBCIS e pIS zerados): fica so o valor,
     * sem a base e a aliquota Ad Valorem zeradas.
     */
    private function impostoSeletivo(?DOMNode $is): ?array
    {
        $tributo = $this->tributo($is, 'vBCIS', 'pIS', 'vIS');
        if ($tributo !== null && $this->value('adRemIS', $is) !== null
            && (float) $this->value('vBCIS', $is) == 0 && (float) $this->value('pIS', $is) == 0
        ) {
            $tributo['base'] = null;
            $tributo['aliquota'] = null;
        }
        return $tributo;
    }

    /** IS Ad Rem ou misto (NT 2026.010 4.6): base qTrib uTrib e aliquota R$ por uTrib; o valor fica no IS. */
    private function impostoSeletivoAdRem(?DOMNode $is): ?array
    {
        $adRem = $this->value('adRemIS', $is);
        if ($adRem === null) {
            return null;
        }
        $unidade = $this->value('uTrib', $is);
        return [
            'base' => $this->quantidade($this->value('qTrib', $is), $unidade),
            'aliquota' => $this->adRem($adRem, $unidade),
            'valor' => null,
        ];
    }

    /** Base do monofasico: quantidade do Ad Rem (IBS, depois CBS) ou valor do Ad Valorem. */
    private function baseMonofasico(array $grupos, string $tagQuantidade, string $tagValor): ?array
    {
        $base = $this->quantidade($this->value($tagQuantidade, $grupos['ibsAdRem']))
            ?? $this->quantidade($this->value($tagQuantidade, $grupos['cbsAdRem']))
            ?? $this->dinheiroOuNulo($this->value($tagValor, $grupos['ibsAdValorem']))
            ?? $this->dinheiroOuNulo($this->value($tagValor, $grupos['cbsAdValorem']));
        return $base === null ? null : ['base' => $base, 'aliquota' => null, 'valor' => null];
    }

    private function tributoAdRem(?DOMNode $grupo, string $tagAliquota, string $tagValor): ?array
    {
        if ($grupo === null) {
            return null;
        }
        return [
            'base' => null,
            'aliquota' => $this->adRem($this->value($tagAliquota, $grupo)),
            'valor' => $this->dinheiroOuNulo($this->value($tagValor, $grupo)),
        ];
    }

    /** Aliquota especifica (Ad Rem): R$ com 4 casas, seguido de /unidade quando houver; nunca %. */
    private function adRem(?string $valor, ?string $unidade = null): ?string
    {
        if ($valor === null) {
            return null;
        }
        return 'R$ ' . number_format((float) $valor, 4, ',', '.') . ($unidade ? '/' . $unidade : '');
    }

    /** Base Ad Rem: quantidade com 4 casas, seguida da unidade quando houver. */
    private function quantidade(?string $valor, ?string $unidade = null): ?string
    {
        if ($valor === null) {
            return null;
        }
        return number_format((float) $valor, 4, ',', '.') . ($unidade ? ' ' . $unidade : '');
    }

    public function descricaoCrt(): string
    {
        $crt = $this->value('CRT', $this->emit);
        if ($crt === null) {
            return '';
        }
        return isset(self::CRT[$crt]) ? $crt . ' - ' . self::CRT[$crt] : $crt;
    }

    private function bateComVItem(float $vItem, float $valor): bool
    {
        return abs($vItem - $valor) <= self::TOLERANCIA_VITEM + 1e-9;
    }

    /** Faturamento Direto de veiculos novos (tpOp = 2): vItem segue a NT 2026.008 VB01-20. */
    private function faturamentoDireto(DOMElement $det): bool
    {
        return $this->value('prod/veicProd/tpOp', $det) === '2';
    }

    /**
     * IBS, CBS, IS e monofasicos do item: o que vItem soma alem da composicao comercial.
     * No Faturamento Direto (VB01-20), vItem nao soma os monofasicos.
     */
    private function tributosDoValorItem(DOMElement $det): float
    {
        $imposto = $this->node('imposto', $det);
        $caminhos = ['IBSCBS/gIBSCBS/vIBS', 'IBSCBS/gIBSCBS/gCBS/vCBS', 'IS/vIS'];
        if (!$this->faturamentoDireto($det)) {
            $caminhos[] = 'IBSCBS/gIBSCBSMono/vTotIBSMonoItem';
            $caminhos[] = 'IBSCBS/gIBSCBSMono/vTotCBSMonoItem';
        }
        $soma = 0.0;
        foreach ($caminhos as $caminho) {
            $soma += $this->numero($caminho, $imposto);
        }
        return $soma;
    }

    /**
     * Composicao de vItem sem os novos tributos (NT 2026.008 VB01-10). vServ nao existe no item e vale 0.
     * No Faturamento Direto (VB01-20), vItem nao soma vICMSST, vICMSMonoReten, vFCPST nem vIPIDevol.
     */
    private function composicaoComercial(DOMElement $det): float
    {
        $prod = $this->node('prod', $det);
        $imposto = $this->node('imposto', $det);
        $icms = $this->primeiroFilho($this->node('ICMS', $imposto));
        $valor = $this->numero('vProd', $prod) - $this->numero('vDesc', $prod);
        if ($this->value('indDeduzDeson', $icms) === '1') {
            $valor -= $this->numero('vICMSDeson', $icms);
        }
        $faturamentoDireto = $this->faturamentoDireto($det);
        if (!$faturamentoDireto) {
            foreach (['vICMSST', 'vICMSMonoReten', 'vFCPST'] as $tag) {
                $valor += $this->numero($tag, $icms);
            }
        }
        foreach (['vFrete', 'vSeg', 'vOutro'] as $tag) {
            $valor += $this->numero($tag, $prod);
        }
        $valor += $this->numero('II/vII', $imposto) + $this->numero('IPI/IPITrib/vIPI', $imposto);
        if (!$faturamentoDireto) {
            $valor += $this->numero('impostoDevol/IPI/vIPIDevol', $det);
        }
        if ($this->value('PISST/indSomaPISST', $imposto) === '1') {
            $valor += $this->numero('PISST/vPIS', $imposto);
        }
        if ($this->value('COFINSST/indSomaCOFINSST', $imposto) === '1') {
            $valor += $this->numero('COFINSST/vCOFINS', $imposto);
        }
        return $valor;
    }

    private function numero(string $caminho, ?DOMNode $contexto): float
    {
        return (float) $this->value($caminho, $contexto);
    }

    /** NT 2026.010 4.3: com gRed no grupo do tributo, vale a aliquota efetiva desse grupo. */
    private function aliquota(DOMNode $tributo, string $tagAliquota): ?string
    {
        $efetiva = $this->value('gRed/pAliqEfet', $tributo);
        return $efetiva !== null ? $efetiva : $this->value($tagAliquota, $tributo);
    }

    private function money(?string $valor): string
    {
        return number_format((float) $valor, 2, ',', '.');
    }

    /** 2 a 4 casas decimais, sem zeros a direita alem da segunda: 0.1000 -> 0,10%; 0.0350 -> 0,035%. */
    private function percent(?string $valor): string
    {
        list($inteiro, $decimais) = explode(',', number_format((float) $valor, 4, ',', '.'));
        return $inteiro . ',' . str_pad(rtrim($decimais, '0'), 2, '0') . '%';
    }

    private function value(string $caminho, ?DOMNode $contexto): ?string
    {
        $node = $this->node($caminho, $contexto);
        return $node === null ? null : trim($node->nodeValue);
    }

    private function node(string $caminho, ?DOMNode $contexto): ?DOMNode
    {
        if ($contexto === null) {
            return null;
        }
        $passos = array_map(function ($tag) {
            return '*[local-name()="' . $tag . '"]';
        }, explode('/', $caminho));
        return $this->first(implode('/', $passos), $contexto);
    }

    private function first(string $expressao, ?DOMNode $contexto = null): ?DOMNode
    {
        $lista = $this->xpath->query($expressao, $contexto);
        return ($lista !== false && $lista->length > 0) ? $lista->item(0) : null;
    }

    /** CST (regime normal) ou CSOSN (Simples), precedido da origem, como na coluna O/CST do DANFE. */
    private function situacaoIcms(?DOMNode $icms): ?array
    {
        if ($icms === null) {
            return null;
        }
        $origem = (string) $this->value('orig', $icms);
        $cst = $this->value('CST', $icms);
        if ($cst !== null) {
            return ['CST', $origem . $cst];
        }
        $csosn = $this->value('CSOSN', $icms);
        return $csosn === null ? null : ['CSOSN', $origem . $csosn];
    }

    private function tributo(?DOMNode $grupo, ?string $base, ?string $aliquota, ?string $valor): ?array
    {
        if ($grupo === null) {
            return null;
        }
        return [
            'base' => $base === null ? null : $this->dinheiroOuNulo($this->value($base, $grupo)),
            'aliquota' => $aliquota === null ? null : $this->percentualOuNulo($this->value($aliquota, $grupo)),
            'valor' => $valor === null ? null : $this->dinheiroOuNulo($this->value($valor, $grupo)),
        ];
    }

    /** IBS UF, IBS Mun e CBS: aliquota efetiva do proprio grupo quando houver gRed (NT 2026.010 4.3). */
    private function tributoIbsCbs(?DOMNode $grupo, string $tagAliquota, string $tagValor): ?array
    {
        if ($grupo === null) {
            return null;
        }
        return [
            'base' => null,
            'aliquota' => $this->percentualOuNulo($this->aliquota($grupo, $tagAliquota)),
            'valor' => $this->dinheiroOuNulo($this->value($tagValor, $grupo)),
        ];
    }

    private function dinheiroOuNulo(?string $valor): ?string
    {
        return $valor === null ? null : $this->money($valor);
    }

    private function percentualOuNulo(?string $valor): ?string
    {
        return $valor === null ? null : $this->percent($valor);
    }

    private function primeiroFilho(?DOMNode $grupo): ?DOMNode
    {
        return $grupo === null ? null : $this->first('*[1]', $grupo);
    }
}
