<?php

namespace App\Entity;

use App\Repository\AerodromeRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Intl\Countries;
use function Symfony\Component\String\u;

#[ORM\Entity(repositoryClass: AerodromeRepository::class)]
#[ORM\Table(name: 'aerodrome')]
#[ORM\UniqueConstraint(name: 'UNIQ_AERODROME_SOURCE', fields: ['sourceId'])]
#[ORM\Index(name: 'IDX_AERODROME_SEARCH', fields: ['searchIndex'])]
class Aerodrome
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $sourceId = 0;

    #[ORM\Column(length: 4, nullable: true)]
    private ?string $icaoCode = null;

    #[ORM\Column(length: 255)]
    private string $name = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $municipality = null;

    /** Code ISO 3166-1 alpha-2 (FR, CH…). */
    #[ORM\Column(length: 2)]
    private string $country = 'FR';

    #[ORM\Column]
    private float $latitude = 0.0;

    #[ORM\Column]
    private float $longitude = 0.0;

    /** Nom + commune + pays + OACI en ASCII minuscule, pour une recherche insensible aux accents. */
    #[ORM\Column(length: 512)]
    private string $searchIndex = '';

    public static function normalizeForSearch(string $text): string
    {
        $ascii = u($text)->ascii()->lower()->toString();

        // « Bailleau-Armenonville » et « Bailleau Armenonville » doivent se rejoindre : toute ponctuation devient un espace.
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $ascii));
    }

    public function getId(): ?int { return $this->id; }
    public function getSourceId(): int { return $this->sourceId; }
    public function setSourceId(int $sourceId): static { $this->sourceId = $sourceId; return $this; }
    public function getIcaoCode(): ?string { return $this->icaoCode; }
    public function setIcaoCode(?string $icaoCode): static { $this->icaoCode = $icaoCode; return $this; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = $name; return $this; }
    public function getMunicipality(): ?string { return $this->municipality; }
    public function setMunicipality(?string $municipality): static { $this->municipality = $municipality; return $this; }
    public function getCountry(): string { return $this->country; }
    public function setCountry(string $country): static { $this->country = $country; return $this; }

    /** Ex. « Suisse » pour CH. */
    public function getCountryName(): string
    {
        return Countries::exists($this->country) ? Countries::getName($this->country, 'fr') : $this->country;
    }

    public function getLatitude(): float { return $this->latitude; }
    public function setLatitude(float $latitude): static { $this->latitude = $latitude; return $this; }
    public function getLongitude(): float { return $this->longitude; }
    public function setLongitude(float $longitude): static { $this->longitude = $longitude; return $this; }
    public function getSearchIndex(): string { return $this->searchIndex; }

    public function refreshSearchIndex(): static
    {
        $this->searchIndex = self::normalizeForSearch(implode(' ', array_filter([$this->name, $this->municipality, $this->getCountryName(), $this->icaoCode])));

        return $this;
    }

    /**
     * Ex. si le nom contient la commune : « Megève Altiport · LFHM ».
     * Ex. sinon, la commune est ajoutée entre parenthèses : « Altiport (Megève) · LFHM ».
     * Ex. hors de France, le pays suit la commune : « Montricher Airfield (Suisse) · LSTR ».
     */
    public function getLabel(): string
    {
        $place = [];
        if ($this->municipality !== null && mb_stripos($this->name, $this->municipality) === false) {
            $place[] = $this->municipality;
        }
        if ($this->country !== 'FR') {
            $place[] = $this->getCountryName();
        }

        $label = $this->name;
        if ($place !== []) {
            $label .= ' (' . implode(', ', $place) . ')';
        }
        if ($this->icaoCode !== null) {
            $label .= ' · ' . $this->icaoCode;
        }

        return $label;
    }

    public function __toString(): string
    {
        return $this->getLabel();
    }
}
