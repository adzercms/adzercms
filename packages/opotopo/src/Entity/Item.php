<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Entity;

use AdzerCMS\Opotopo\GitSource;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Opotopo\SellerApi\Problem;
use Opotopo\SellerApi\Sync\ItemState;

#[ORM\Entity]
#[ORM\Table(name: 'opotopo_item')]
#[ORM\UniqueConstraint(name: 'uniq_opotopo_item_catalog_item_key', columns: ['catalog', 'item_key'])]
#[ORM\Index(name: 'idx_opotopo_item_error', columns: ['error'])]
class Item
{
    public const GIT_SOURCE = 'packageGitSource';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64)]
    private string $catalog;

    #[ORM\Column(length: 190)]
    private string $itemKey;

    #[ORM\Column(length: 255)]
    private string $sku;

    #[ORM\Column(type: Types::GUID, nullable: true)]
    private ?string $advertisementId;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $fingerprint;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $error;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $errorDetails;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $errorText;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $remarks;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $gitSource;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $syncedAt;

    public function __construct(string $catalog, ItemState $state)
    {
        $this->catalog = $catalog;
        $this->itemKey = $state->key;
        $this->sku = $state->sku;
        $this->advertisementId = $state->advertisementId;
        $this->fingerprint = $state->fingerprint;
        $this->error = $state->error;
        $this->errorDetails = $state->errorDetails;
        $this->errorText = $state->errorText;
        ['remarks' => $this->remarks, 'gitSource' => $this->gitSource] = self::remarked($state);
        $this->syncedAt = $state->syncedAt;
    }

    /** @return array{remarks: ?array<string, mixed>, gitSource: ?array<string, mixed>} */
    public static function remarked(ItemState $state): array
    {
        $remarks = $state->remarks ?? [];
        $source = $remarks[self::GIT_SOURCE] ?? null;
        unset($remarks[self::GIT_SOURCE]);

        return ['remarks' => $remarks ?: null, 'gitSource' => \is_array($source) ? $source : null];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCatalog(): string
    {
        return $this->catalog;
    }

    public function getKey(): string
    {
        return $this->itemKey;
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function refusal(): string
    {
        return Problem::reason((string) $this->error, $this->errorText, $this->errorDetails);
    }

    /** @return array<string, mixed> */
    public function getRemarks(): array
    {
        return $this->remarks ?? [];
    }

    public function getGitSource(): GitSource
    {
        return new GitSource($this, $this->gitSource ?? []);
    }
}
