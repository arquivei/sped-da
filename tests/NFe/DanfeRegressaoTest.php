<?php

namespace NFePHP\DA\Tests\NFe;

use NFePHP\DA\Tests\Support\DanfeTestCase;

/**
 * Notas que nao podem mudar com a NT 2026.010 v1.10: snapshots gravados com a v0.2.7.4.
 */
class DanfeRegressaoTest extends DanfeTestCase
{
    public function testNotaRtc2026RetratoIgualAV0274(): void
    {
        $this->assertSnapshot('nfe_rtc_2026_P', $this->render('nfe_rtc_2026.xml', 'P'));
    }

    public function testNotaRtc2026PaisagemIgualAV0274(): void
    {
        $this->assertSnapshot('nfe_rtc_2026_L', $this->render('nfe_rtc_2026.xml', 'L'));
    }

    public function testNotaSemRtcIgualAV0274(): void
    {
        $this->assertSnapshot('nfe_sem_rtc_P', $this->render('nfe_sem_rtc.xml', 'P'));
    }

    public function testPdfTextLeOsValoresDoItem(): void
    {
        $strings = $this->render('nfe_rtc_2026.xml');
        $this->assertContains('VLR UNIT', $strings);
        $this->assertContains('44,9900', $strings);
        $this->assertContains('5.398,80', $strings);
    }
}
