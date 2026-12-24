<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions;

use AdzerCMS\Core\Module\Opotopo;
use AdzerCMS\Extensions\Entity\ExtensionPlacement;
use AdzerCMS\Extensions\Repository\ExtensionRepository;
use AdzerCMS\Opotopo\ItemRegistry;
use AdzerCMS\Opotopo\Synced;
use Doctrine\ORM\EntityManagerInterface;
use Opotopo\SellerApi\Api\BookmarkApi;
use Opotopo\SellerApi\Api\Model\MoveCollectionItemsRequestDto;
use Opotopo\SellerApi\SellerApiClient;

// ACMS-EXT-0026
final readonly class CollectionPlacement implements Synced
{
    public function __construct(
        private ExtensionRepository $extensions,
        private ItemRegistry $items,
        private EntityManagerInterface $em,
    ) {
    }

    public function synced(SellerApiClient $client): void
    {
        $listings = $this->items->advertisements(ExtensionsListings::NAME);
        $wanted = [];
        foreach ($this->extensions->listed() as $extension) {
            $advertisement = null === $extension->getAuthor() ? $listings[$extension->getName()] ?? null : $extension->getAdvertisement();
            if (null !== $advertisement) {
                $wanted[$advertisement] = true;
            }
        }

        $held = [];
        foreach ($this->em->getRepository(ExtensionPlacement::class)->findAll() as $placement) {
            $held[$placement->getAdvertisement()] = $placement;
        }

        $collections = new BookmarkApi($client);
        $gone = array_diff_key($held, $wanted);
        if ([] !== $gone) {
            $collections->collectionMoveItems(new MoveCollectionItemsRequestDto(['collectionId' => null, 'advertisementIds' => array_map(strval(...), array_keys($gone))]));
            foreach ($gone as $placement) {
                $this->em->remove($placement);
            }
            $this->em->flush();
        }

        $added = array_map(strval(...), array_keys(array_diff_key($wanted, $held)));
        if ([] !== $added) {
            $collections->collectionMoveItems(new MoveCollectionItemsRequestDto(['collectionId' => Opotopo::COLLECTION_ID, 'advertisementIds' => $added]));
            foreach ($added as $advertisement) {
                $this->em->persist(new ExtensionPlacement($advertisement));
            }
            $this->em->flush();
        }
    }
}
