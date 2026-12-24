<?php

declare(strict_types=1);

namespace AdzerCMS\Stock;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Form\ProductForm;
use AdzerCMS\Shop\Form\ProductSection;
use AdzerCMS\Shop\Form\SectionPanel;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Stock\Entity\Level;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\Translation\t;

final readonly class StockSection implements ProductSection
{
    public const string KEY = 'stock';
    public const string COUNTED = 'counted';
    public const string QUANTITY = 'quantity';
    public const string SEEN = 'seen';
    public const string WHOLE = 'whole';

    public function __construct(private EntityManagerInterface $em, private Levels $levels)
    {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function stored(Product $product): array
    {
        return $this->levels->counted($product);
    }

    public function panel(ProductForm $form): SectionPanel
    {
        $levels = $this->levels->of([$form->product]);
        $lines = [self::WHOLE => null] + array_map(static fn (array $row): int => (int) $row['id'], $form->rows());
        $stored = array_map(static fn (Level $level): int => $level->getQuantity(), array_filter(array_map(
            static fn (?int $variant): ?Level => $levels[Offer::join((int) $form->product->getId(), $variant)] ?? null,
            $lines,
        )));
        $sent = null !== $form->input(self::KEY);

        return new SectionPanel(t('stock.section'), '@Stock/admin/_section.html.twig', [
            'counted' => $sent ? self::counted($form) : [] !== $levels,
            'quantity' => $sent ? self::typed($form, self::QUANTITY) : $stored,
            'seen' => $sent ? self::typed($form, self::SEEN) : $stored,
            'lines' => array_keys($form->rows()),
        ], '@Stock/admin/_quantity.html.twig');
    }

    public function check(ProductForm $form): array
    {
        if (!self::counted($form)) {
            return [];
        }

        $typed = self::typed($form, self::QUANTITY);
        $range = ['options' => ['min_range' => -Level::LIMIT, 'max_range' => Level::LIMIT]];
        $refusals = [];
        foreach ([] === $form->variants ? [self::WHOLE] : array_keys($form->variants) as $line) {
            if (false === filter_var($typed[$line] ?? '', \FILTER_VALIDATE_INT, $range)) {
                $refusals[self::QUANTITY.'.'.$line] = new Refusal(t('stock.refusal.quantity', ['limit' => Level::LIMIT]));
            }
        }

        return $refusals;
    }

    public function save(ProductForm $form, array $variants): void
    {
        $id = (int) $form->product->getId();
        $lines = [];
        foreach (self::counted($form) ? ([] === $variants ? [self::WHOLE => null] : $variants) : [] as $line => $variant) {
            $lines[Offer::join($id, $variant?->getId())] = [$line, $variant];
        }

        $quantity = self::numbers($form, self::QUANTITY);
        $seen = self::numbers($form, self::SEEN);
        $levels = $this->levels->of([$form->product]);
        foreach ($levels as $key => $level) {
            if (isset($lines[$key])) {
                [$line] = $lines[$key];
                $this->levels->add($level, $quantity[$line] - ($seen[$line] ?? $level->getQuantity()));
            } else {
                $this->em->remove($level);
            }
        }
        foreach (array_diff_key($lines, $levels) as [$line, $variant]) {
            $this->em->persist(new Level($form->product, $variant, $quantity[$line]));
        }
    }

    private static function counted(ProductForm $form): bool
    {
        return isset($form->input(self::KEY)[self::COUNTED]);
    }

    /** @return array<array-key, string> */
    private static function typed(ProductForm $form, string $field): array
    {
        $lines = $form->input(self::KEY)[$field] ?? [];

        return array_map(trim(...), array_filter(\is_array($lines) ? $lines : [], is_string(...)));
    }

    /** @return array<array-key, int> */
    private static function numbers(ProductForm $form, string $field): array
    {
        return array_map(intval(...), array_filter(self::typed($form, $field), is_numeric(...)));
    }
}
