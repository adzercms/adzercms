<?php

declare(strict_types=1);

namespace AdzerCMS\Posts\Tests;

use AdzerCMS\Contracts\Notice\Post;
use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Posts\Entity\Publication;
use AdzerCMS\Posts\PostFailed;
use AdzerCMS\Posts\Publications;
use AdzerCMS\Posts\PublicationState;
use AdzerCMS\Posts\Tests\Fixture\Board;
use AdzerCMS\Posts\Tests\Fixture\Diary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\File;
use Twig\Environment;

use function Symfony\Component\Translation\t;

final class PublicationsTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;

    private const LISTING = '/admin/posts';
    private const CHANNEL = ['posts.'.Switches::ENABLED => '1', 'posts.'.Board::PLACE => 'square'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin();
    }

    #[Group('ACMS-POST-0004')]
    #[Group('ACMS-POST-0009')]
    #[Group('ACMS-US-0097')]
    public function testRecordComesOutOnceWithItsPhotosAndOpensInTheChannel(): void
    {
        $this->configure(self::CHANNEL);
        $scratch = (string) tempnam(sys_get_temp_dir(), 'photo');
        file_put_contents($scratch, self::dot());
        $photos = self::service(Photos::class);
        $photo = $photos->path('diary', $photos->store(new File($scratch), 'diary', 100)) ?? self::fail('the photo is stored');
        unlink($scratch);
        $this->submit('1', new Post('Fence', 'Oak, 20 m', 'https://site.example.org/1', [$photo]));

        self::assertSame([['Fence', 'posts.state.waiting']], $this->rows());
        self::assertSame(['published'], $this->send());

        $this->submit('1', new Post('Fence', 'Oak, 25 m'));
        self::assertSame([], $this->send(), 'one record is one post of the channel');
        $publication = $this->publication('Fence');
        self::assertSame([['square', $publication->key(), "Fence\n\nOak, 20 m\n\nhttps://site.example.org/1", ['image/jpeg']]], self::service(Board::class)->posts);
        self::assertSame([['Fence', 'posts.state.published']], $this->rows());
        self::assertSame(Board::ADDRESS.'1', $this->client->getCrawler()->filter('tbody a[target="_blank"]')->attr('href'));

        $this->post(self::LISTING.'/'.$publication->getId().'/drop');
        self::assertSame(self::phrase('posts.refusal.state'), self::toast($this->client->followRedirect(), 'error'));
    }

    #[Group('ACMS-POST-0005')]
    #[Group('ACMS-POST-0007')]
    #[Group('ACMS-POST-0016')]
    #[Group('ACMS-US-0097')]
    public function testRefusedPublicationIsRepeatedByTheOwnerWithTheCurrentRecord(): void
    {
        $this->configure(self::CHANNEL);
        $board = self::service(Board::class);
        $board->failures['Gate'] = new PostFailed(t('the bot is not an administrator'));
        $this->submit('1', new Post('Gate', 'Steel'));
        $this->submit('2', new Post('Fence', 'Oak'));

        self::assertSame(['refused', 'published'], $this->send(), 'a refusal does not hold the next post');
        self::assertSame([], $this->send(), 'a refused post waits for the owner');
        $page = $this->client->request('GET', self::LISTING);
        self::assertStringContainsString('the bot is not an administrator', $page->filter('tbody')->text());
        self::assertSame('1', trim($page->filter('a[href="'.self::LISTING.'"] .badge')->first()->text()));

        unset($board->failures['Gate']);
        self::service(Diary::class)->records['1'] = new Post('Gate', 'Steel, painted');
        $this->post(self::LISTING.'/'.$this->publication('Gate')->getId().'/repeat');
        self::assertSame(self::phrase('posts.repeated'), self::toast($this->client->followRedirect(), 'success'));

        self::assertSame(['published'], $this->send());
        self::assertSame("Gate\n\nSteel, painted", end($board->posts)[2] ?? null);
    }

    #[Group('ACMS-POST-0007')]
    public function testBusyChannelIsAskedAgainWithGrowingPausesUpToTheLimit(): void
    {
        $clock = self::mockTime('2026-12-24 12:00:00');
        $this->configure(self::CHANNEL);
        self::service(Board::class)->failures['Gate'] = new PostFailed(t('too many requests'), again: true);
        $this->submit('1', new Post('Gate'));

        $states = [];
        for ($attempt = 0; $attempt < Publications::ATTEMPTS; ++$attempt) {
            $states[] = $this->send();
            self::assertSame([], $this->send(), 'the next attempt waits for its pause');
            $clock->sleep(60 * 2 ** $attempt);
        }

        self::assertSame([...array_fill(0, Publications::ATTEMPTS - 1, ['waiting']), ['refused']], $states);
        self::assertSame('too many requests', $this->publication('Gate')->getReason());
    }

    #[Group('ACMS-POST-0006')]
    #[Group('ACMS-US-0097')]
    public function testInterruptedPublicationIsNotSentTwice(): void
    {
        $this->configure(self::CHANNEL);
        $board = self::service(Board::class);
        $board->failures['Gate'] = new \DomainException('the run is cut short');
        $this->submit('1', new Post('Gate'));
        try {
            $this->send();
            self::fail('the run is not cut short');
        } catch (\DomainException) {
            $board->failures = [];
        }

        self::assertSame([], $this->send());
        self::assertSame([], $board->posts);
        self::assertSame(PublicationState::Refused, $this->publication('Gate')->getState());
        self::assertStringContainsString(self::phrase('posts.interrupted'), $this->client->request('GET', self::LISTING)->filter('tbody')->text());
    }

    #[Group('ACMS-POST-0004')]
    #[Group('ACMS-POST-0005')]
    #[Group('ACMS-US-0097')]
    public function testPublicationLeavesWithItsRecordAndByTheOwner(): void
    {
        $this->submit('1', new Post('Unconnected'));
        self::assertSame([], $this->rows(), 'without a channel there is nothing to publish');
        self::assertStringContainsString(self::phrase('posts.unconnected'), $this->client->getCrawler()->text());

        $this->configure(self::CHANNEL);
        $this->submit('2', new Post('Gone'));
        $this->submit('3', new Post('Dropped'));
        unset(self::service(Diary::class)->records['2']);
        $this->post(self::LISTING.'/'.$this->publication('Dropped')->getId().'/drop');
        self::assertSame(self::phrase('posts.dropped'), self::toast($this->client->followRedirect(), 'success'));

        self::assertSame([], $this->send());
        self::assertSame([], $this->rows());
        self::assertSame([], self::service(Board::class)->posts);
    }

    #[Group('ACMS-POST-0002')]
    public function testPublicationWaitsForItsChannelSwitchedOff(): void
    {
        $this->configure(self::CHANNEL);
        $this->submit('1', new Post('Gate'));
        $this->configure(['posts.'.Switches::ENABLED => '']);

        self::assertSame([], $this->send());
        self::assertSame([['Gate', 'posts.state.waiting']], $this->rows());

        $this->configure(self::CHANNEL);
        self::assertSame(['published'], $this->send());
    }

    #[Group('ACMS-POST-0015')]
    #[Group('ACMS-US-0097')]
    public function testMarkNamesTheConnectedChannels(): void
    {
        $this->configure(self::CHANNEL);

        $mark = new Crawler(self::service(Environment::class, 'twig')->render('@Posts/_mark.html.twig', ['channels' => self::service(Publications::class)->channels(), 'on' => true]));

        self::assertSame(self::phrase('posts.mark', ['channels' => Board::NAME]), trim($mark->filter('label')->text()));
        self::assertCount(1, $mark->filter('input[name="'.Publications::MARK.'"][checked]'));
    }

    /** @return iterable<string, array{Post, int, string}> */
    public static function messages(): iterable
    {
        $wide = str_repeat("\u{1F527}", 2);
        yield 'the whole within the limit' => [new Post('Gate', ' Steel ', 'https://a.example/1'), 40, "Gate\n\nSteel\n\nhttps://a.example/1"];
        yield 'the text is cut by a word' => [new Post('Gate', 'Steel gate with a lock', 'https://a.example/1'), 40, "Gate\n\nSteel gate…\n\nhttps://a.example/1"];
        yield 'no room for the text' => [new Post('Gate', 'Steel', 'https://a.example/1'), 27, "Gate\n\nhttps://a.example/1"];
        yield 'a character out of the basic plane takes two units' => [new Post('Gate', $wide.' '.$wide), 14, "Gate\n\n".$wide.'…'];
        yield 'the title alone' => [new Post('Gate'), 40, 'Gate'];
    }

    #[DataProvider('messages')]
    #[Group('ACMS-POST-0008')]
    public function testMessageKeepsTheTitleAndTheAddressWithinTheLimit(Post $post, int $limit, string $message): void
    {
        self::assertSame($message, $post->message($limit));
    }

    private function submit(string $record, Post $post): void
    {
        $diary = self::service(Diary::class);
        $diary->records[$record] = $post;
        self::service(Publications::class)->submit($diary, $record);
    }

    /** @return list<string> */
    private function send(): array
    {
        $run = self::command('adzercms:posts');
        self::assertSame(Command::SUCCESS, $run->execute([]));

        return array_map(static fn (string $line): string => substr($line, (int) strrpos($line, ' ') + 1), array_values(array_filter(explode("\n", trim($run->getDisplay())), static fn (string $line): bool => '' !== $line)));
    }

    /** @return list<array{string, string}> */
    private function rows(): array
    {
        $states = [];
        foreach (PublicationState::cases() as $state) {
            $states[self::phrase('posts.state.'.$state->value)] = 'posts.state.'.$state->value;
        }

        return $this->client->request('GET', self::LISTING)->filter('tbody tr')->reduce(static fn (Crawler $row): bool => $row->filter('td')->count() > 1)->each(
            static fn (Crawler $row): array => [trim($row->filter('td')->eq(1)->text()), $states[trim($row->filter('td')->eq(3)->filter('.badge')->text())] ?? ''],
        );
    }

    private function publication(string $title): Publication
    {
        $publication = $this->em->getRepository(Publication::class)->findOneBy(['title' => $title]) ?? self::fail(\sprintf('no publication of %s', $title));
        $this->em->refresh($publication);

        return $publication;
    }
}
