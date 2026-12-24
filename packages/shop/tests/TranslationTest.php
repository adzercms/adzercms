<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Account\LanguageName;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SplitHosts;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use AdzerCMS\Shop\Tests\Fixture\Clerk;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class TranslationTest extends ShopTestCase
{
    use Configuration;
    use SplitHosts;

    private const string CATEGORY = '/admin/shop/categories/';
    private const string PRODUCT = '/admin/shop/products/';

    #[Group('ACMS-CORE-1314')]
    #[Group('ACMS-CORE-1320')]
    #[Group('ACMS-CORE-1349')]
    #[Group('ACMS-US-0107')]
    public function testOwnerTranslatesTheCatalogNextToItsTexts(): void
    {
        $this->bilingual();
        $category = $this->category('Кружки');
        $product = $this->product($category, 'Кружка', null, ['250 мл' => '450'], description: 'Керамика ручной работы');

        $this->edit(self::CATEGORY.$category->getId(), ['name' => 'Кружки', 'translations' => ['en' => ['name' => 'Mugs']]]);
        self::assertResponseIsSuccessful();
        $this->edit(self::PRODUCT.$product->getId(), [
            'category' => (string) $category->getId(),
            'name' => 'Кружка',
            'description' => 'Керамика ручной работы',
            'translations' => ['en' => ['name' => 'Mug', 'description' => '']],
            'variants' => [['id' => (string) $product->getVariants()[0]->getId(), 'name' => '250 мл', 'price' => '450', 'translations' => ['en' => ['name' => '250 ml']]]],
            'active' => '1',
        ]);
        self::assertResponseRedirects(self::PRODUCT.$product->getId(), 303);

        $form = $this->client->request('GET', self::PRODUCT.$product->getId());
        self::assertSame(['Кружка', 'Mug', '250 мл', '250 ml'], array_map(
            static fn (string $name): ?string => $form->filter('input[name="'.$name.'"]')->attr('value'),
            ['name', 'translations[en][name]', 'variants[0][name]', 'variants[0][translations][en][name]'],
        ));

        $field = self::phrase('core.journal.translation', ['field' => self::phrase('shop.column.name'), 'language' => self::phrase(new LanguageName('en'))]);
        self::assertEqualsCanonicalizing(
            [['Кружки', $field, '—', 'Mugs'], ['Кружка', $field, '—', 'Mug'], ['Кружка, 250 мл', $field, '—', '250 ml']],
            array_filter(
                $this->arrive('/admin/journal')->filter('tbody tr')->each(static fn (Crawler $row): array => \array_slice($row->filter('td')->each(static fn (Crawler $cell): string => trim($cell->text())), 3)),
                static fn (array $row): bool => '—' !== $row[1],
            ),
            'the journal names the language of the edited text',
        );

        self::assertSame(['Кружки', 'Кружка', '250 мл', 'Керамика ручной работы'], $this->shown(self::SITE, $product));
        self::assertSame(['Mugs', 'Mug', '250 ml', 'Керамика ручной работы'], $this->shown(self::ZONE, $product), 'a text without a translation stays as it is');
    }

    #[Group('ACMS-SHOP-0211')]
    public function testCategoryWithoutTranslationOfItsShortNameIsLabelledByTheFullOne(): void
    {
        $this->bilingual();
        $category = $this->category('Кружки и чашки');
        $category->change('Кружки и чашки', null, 'Кружки');
        $category->translate(['en' => ['name' => 'Mugs and cups']]);
        $this->em->flush();
        $this->em->clear();
        $stored = $this->em->find(Category::class, $category->getId()) ?? self::fail('the category is stored');
        $labels = static fn (): array => [$stored->label(), self::service(Zones::class)->within('en', $stored->label(...))];

        self::assertSame(['Кружки', 'Mugs and cups'], $labels());

        $stored->translate(['en' => ['name' => 'Mugs and cups', 'shortName' => 'Mugs']]);
        self::assertSame(['Кружки', 'Mugs'], $labels());
    }

    #[Group('ACMS-CORE-1329')]
    #[Group('ACMS-SHOP-0108')]
    public function testLongTranslationIsRefusedAtItsField(): void
    {
        $this->bilingual();
        $category = $this->category('Кружки');
        $product = $this->product($category, 'Кружка');
        $long = str_repeat('a', Product::NAME + 1);

        $page = $this->edit(self::PRODUCT.$product->getId(), [
            'category' => (string) $category->getId(),
            'name' => 'Кружка',
            'translations' => ['en' => ['name' => $long]],
            'variants' => [['name' => '250 мл', 'price' => '450', 'translations' => ['en' => ['name' => $long]]]],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            array_map(static fn (int $limit): string => self::phrase('core.form.translation', ['limit' => $limit]), [Product::NAME, Variant::NAME]),
            $page->filter('.field-refusal')->each(static fn (Crawler $refusal): string => trim($refusal->text())),
        );
        self::assertSame($long, $page->filter('input[name="translations[en][name]"]')->attr('value'));

        $dialog = $this->edit(self::CATEGORY.$category->getId(), ['name' => 'Кружки', 'translations' => ['en' => ['shortName' => $long]]]);
        self::assertSame(self::phrase('core.form.translation', ['limit' => Category::SHORT]), trim($dialog->filter('.field-refusal')->text()));
    }

    #[Group('ACMS-SHOP-0339')]
    #[Group('ACMS-US-0084')]
    public function testModuleComposesATextOfTheProductInTheLanguageOfItsField(): void
    {
        $this->bilingual();
        $mugs = $this->category('Кружки');
        $plates = $this->category('Тарелки', 2);
        $plates->translate(['en' => ['name' => 'Plates']]);
        $this->em->flush();
        $product = $this->product($mugs, 'Кружка');
        $address = self::PRODUCT.$product->getId();
        $sent = ['category' => (string) $plates->getId(), 'name' => 'Набор', 'price' => '450', 'description' => 'Шесть штук', 'translations' => ['en' => ['name' => 'Set', 'description' => 'Six pieces']]];

        self::assertSame(
            ['compose-name' => $address.'/text/name', 'compose-name-en' => $address.'/text/name?language=en', 'compose-description' => $address.'/text/description', 'compose-description-en' => $address.'/text/description?language=en'],
            array_column($this->arrive($address)->filter('button[id^="compose-"]')->each(static fn (Crawler $button): array => [$button->attr('id'), $button->attr('hx-post')]), 1, 0),
        );

        self::assertSame(['Тарелки 450 name '.Clerk::SENIOR, 'Set'], self::typed($this->post($address.'/text/name', $sent)), 'the category goes from the form');
        self::assertSame(['Шесть штук', 'Plates 450 description '.Clerk::SENIOR], self::typed($this->post($address.'/text/description?language=en', $sent)));

        $refused = $this->post($address.'/text/name?language=en', ['price' => ''] + $sent);
        self::assertSame(['Набор', 'Set'], self::typed($refused), 'a refusal keeps what is typed');
        self::assertSame(Clerk::REFUSAL, trim((string) $refused->filter('input[lang="en"]')->closest('label')?->filter('.field-refusal')->text()));

        $this->post($address.'/text/name?language=de', $sent);
        self::assertResponseStatusCodeSame(404);
        self::assertSame('Кружка', $this->em->getRepository(Product::class)->findOneBy([])?->getName(), 'nothing is saved');
    }

    /** @return list<string> */
    private static function typed(Crawler $fields): array
    {
        return $fields->filter('input, textarea')->each(static fn (Crawler $field): string => 'textarea' === $field->nodeName() ? $field->text() : (string) $field->attr('value'));
    }

    private function bilingual(): void
    {
        $this->configure([Language::NAME => 'ru', Field::key(Language::NAME, 'en') => 'en']);
        $this->signInOwner();
    }

    /** @return list<string> */
    private function shown(string $host, Product $product): array
    {
        $page = $this->client->request('GET', $host.'/shop/'.$product->getId());
        self::assertResponseIsSuccessful();

        return array_map(
            static fn (string $place): string => $page->filter($place)->first()->text(),
            ['a[href$="/shop/category/'.$product->getCategory()->getId().'"]', 'h1', '.choices label span', '.page-lead'],
        );
    }
}
