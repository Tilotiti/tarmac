<?php

namespace App\Tests\Entity;

use App\Entity\Aerodrome;
use PHPUnit\Framework\TestCase;

class AerodromeTest extends TestCase
{
    public function testLabelOmitsMunicipalityWhenNameContainsIt(): void
    {
        $aerodrome = (new Aerodrome())
            ->setName('Megève Altiport')
            ->setMunicipality('Megève')
            ->setIcaoCode('LFHM');

        $this->assertSame('Megève Altiport · LFHM', $aerodrome->getLabel());
    }

    public function testLabelAddsMunicipalityAndOmitsMissingIcao(): void
    {
        $withMunicipality = (new Aerodrome())
            ->setName('Altiport')
            ->setMunicipality('Megève');

        $this->assertSame('Altiport (Megève)', $withMunicipality->getLabel());

        $withoutMunicipality = (new Aerodrome())
            ->setName('Bailleau')
            ->setIcaoCode('LFFL');

        $this->assertSame('Bailleau · LFFL', $withoutMunicipality->getLabel());
    }

    public function testNormalizeForSearchStripsAccentsAndCase(): void
    {
        $this->assertSame('megeve altiport', Aerodrome::normalizeForSearch('  Megève   ALTIPORT '));
    }

    public function testRefreshSearchIndexConcatenatesNameMunicipalityIcao(): void
    {
        $aerodrome = (new Aerodrome())
            ->setName('Megève Altiport')
            ->setMunicipality('Megève')
            ->setIcaoCode('LFHM')
            ->refreshSearchIndex();

        $this->assertSame('megeve altiport megeve france lfhm', $aerodrome->getSearchIndex());
    }

    public function testLabelAndSearchIndexNameTheCountryOutsideFrance(): void
    {
        $montricher = (new Aerodrome())
            ->setName('Montricher Airfield')
            ->setMunicipality('Montricher')
            ->setCountry('CH')
            ->setIcaoCode('LSTR')
            ->refreshSearchIndex();

        $this->assertSame('Montricher Airfield (Suisse) · LSTR', $montricher->getLabel());
        $this->assertSame('montricher airfield montricher suisse lstr', $montricher->getSearchIndex());

        $altiport = (new Aerodrome())
            ->setName('Altiport')
            ->setMunicipality('Saanen')
            ->setCountry('CH');

        $this->assertSame('Altiport (Saanen, Suisse)', $altiport->getLabel());
    }

    public function testNormalizeForSearchTreatsPunctuationAsSpaces(): void
    {
        $this->assertSame('bailleau armenonville', Aerodrome::normalizeForSearch('Bailleau-Armenonville'));
        $this->assertSame('saint remy', Aerodrome::normalizeForSearch("Saint-Rémy"));
    }
}
