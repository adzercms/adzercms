<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Posts\Entity\Publication;
use AdzerCMS\Posts\Tests\Fixture\Board;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Post\PostSection;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;

final class ProductPostsTest extends ShopTestCase
{
    use Configuration;

    private const string FIELD = PostSection::KEY.'['.PostSection::MARK.']';

    private Category $mugs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInOwner();
        $this->mugs = $this->category('Mugs');
        $this->configure(['posts.'.Switches::ENABLED => '1', 'posts.'.Board::PLACE => 'square']);
    }

    #[Group('ACMS-SHOP-0327')]
    #[Group('ACMS-POST-0015')]
    #[Group('ACMS-US-0097')]
    public function testNewProductComesOutWhenItGoesOnTheSite(): void
    {
        $id = (int) $this->product($this->mugs, 'Mug', active: false)->getId();
        self::assertTrue($this->mark($id));

        $this->save($id, active: false, marked: true);
        self::assertSame(0, $this->publications(), 'a product out of the site has no page to lead to');

        $this->save($id, active: true, marked: true, files: ['added' => [$this->picture('front.png')]]);
        self::assertNull($this->mark($id), 'the only channel has the product already');
        $this->send();
        self::assertSame([["Mug\n\nHandmade\n\nhttp://localhost/shop/".$id, ['image/jpeg']]], array_map(static fn (array $post): array => \array_slice($post, 2), self::service(Board::class)->posts));

        $this->save($id, active: true, marked: true);
        self::assertSame(1, $this->publications());
    }

    #[Group('ACMS-SHOP-0327')]
    #[Group('ACMS-POST-0015')]
    #[Group('ACMS-US-0097')]
    public function testProductOnTheSiteComesOutOnlyByTheMarkOfTheOwner(): void
    {
        $id = (int) $this->product($this->mugs, 'Mug')->getId();
        self::assertFalse($this->mark($id));
        $this->save($id, active: true, marked: false);
        self::assertSame(0, $this->publications());

        $this->save($id, active: true, marked: true);
        self::assertSame(1, $this->publications());

        $this->save($id, active: false, marked: false);
        $this->send();
        self::assertSame([], self::service(Board::class)->posts, 'the product left the site before the post came out');
        self::assertTrue($this->mark($id));
    }

    private function mark(int $id): ?bool
    {
        $mark = $this->arrive('/admin/shop/products/'.$id)->filter('#product-sections input[name="'.self::FIELD.'"]');

        return 0 === $mark->count() ? null : null !== $mark->attr('checked');
    }

    /** @param array<string, mixed> $files */
    private function save(int $id, bool $active, bool $marked, array $files = []): void
    {
        $this->edit('/admin/shop/products/'.$id, [
            'category' => (string) $this->mugs->getId(),
            'name' => 'Mug',
            'description' => 'Handmade',
            'price' => '300',
            ...$active ? ['active' => '1'] : [],
            ...$marked ? [PostSection::KEY => [PostSection::MARK => '1']] : [],
        ], $files);
        self::assertResponseRedirects(null, 303);
    }

    private function publications(): int
    {
        return $this->em->getRepository(Publication::class)->count();
    }

    private function send(): void
    {
        self::assertSame(Command::SUCCESS, self::command('adzercms:posts')->execute([]));
    }
}
