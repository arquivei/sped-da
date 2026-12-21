<?php

namespace NFePHP\DA\Tests\Support;

use NFePHP\DA\NFe\Danfe;
use PHPUnit\Framework\TestCase;

abstract class DanfeTestCase extends TestCase
{
    protected const FIXTURES = __DIR__ . '/../fixtures/xml/rtc/';
    protected const SNAPSHOTS = __DIR__ . '/../fixtures/snapshots/';

    /**
     * @return string[]
     */
    protected function render(string $fixture, string $orientacao = 'P'): array
    {
        return PdfText::strings($this->renderPdf(file_get_contents(self::FIXTURES . $fixture), $orientacao));
    }

    protected function renderPdf(string $xml, string $orientacao = 'P'): string
    {
        $danfe = new Danfe($xml);
        $danfe->monta('', $orientacao, 'A4');
        return $danfe->render();
    }

    /**
     * @param string[] $strings
     */
    protected function assertSnapshot(string $nome, array $strings): void
    {
        $arquivo = self::SNAPSHOTS . $nome . '.txt';
        $atual = implode("\n", $strings) . "\n";
        if (getenv('UPDATE_SNAPSHOTS') === '1') {
            file_put_contents($arquivo, $atual);
            $this->markTestIncomplete('Snapshot gravado: ' . $nome);
        }
        $this->assertFileExists($arquivo, 'Snapshot inexistente; rode com UPDATE_SNAPSHOTS=1.');
        $this->assertSame(file_get_contents($arquivo), $atual);
    }
}
