<?php

namespace NFePHP\DA\Tests\Support;

use DOMElement;
use NFePHP\DA\NFe\Danfe;

/**
 * Expõe aos testes os métodos protegidos do DANFE que montam as linhas e a altura do item.
 */
final class DanfeExposta extends Danfe
{
    public function item(int $n): DOMElement
    {
        return $this->det->item($n - 1);
    }

    public function linhas(DOMElement $det): array
    {
        return $this->linhasTributosItem($det);
    }

    public function altura(DOMElement $det, float $w): float
    {
        return $this->alturaItem($det, $w);
    }

    public function larguraItens(): float
    {
        return $this->orientacao == 'P' ? $this->wPrint : $this->wPrint - $this->wCanhoto;
    }
}
