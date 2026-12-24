<?php

declare(strict_types=1);

namespace AdzerCMS\VkCommunity\Tests;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\Post;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Posts\PostFailed;
use AdzerCMS\VkCommunity\VkCommunity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\Translation\TranslatorInterface;

final class VkCommunityTest extends SchemaTestCase
{
    /** @var list<array{string, list<string>, array<array-key, mixed>}> */
    private array $sent = [];

    #[Group('ACMS-POST-0013')]
    #[Group('ACMS-POST-0014')]
    #[Group('ACMS-US-0097')]
    public function testPostGoesToTheWallOfTheCommunityOfTheKeyWithTheLinkToThePage(): void
    {
        $this->answer([new JsonMockResponse(['response' => ['groups' => [['id' => 42]], 'profiles' => []]]), new JsonMockResponse(['response' => ['post_id' => 7]])]);

        self::assertSame('https://vk.ru/wall-42_7', $this->publish());
        self::assertSame([VkCommunity::API.'groups.getById', VkCommunity::API.'wall.post'], array_column($this->sent, 0));
        self::assertContains('Authorization: Bearer community-key', $this->sent[1][1]);
        self::assertSame([
            'owner_id' => '-42',
            'from_group' => '1',
            'message' => "Fence\n\nOak",
            'guid' => '5-1790000000',
            'attachments' => 'https://site.example.org/1',
            'v' => '5.199',
        ], $this->sent[1][2]);
    }

    /** @return iterable<string, array{list<MockResponse|\Throwable>, bool, string, array<string, string>}> */
    public static function refusals(): iterable
    {
        $community = new JsonMockResponse(['response' => ['groups' => [['id' => 42]]]]);
        yield 'a key of a user names no community' => [[new JsonMockResponse(['response' => ['groups' => []]])], false, 'vkcommunity.foreign_key', []];
        yield 'the wall is closed for the key' => [[$community, new JsonMockResponse(['error' => ['error_code' => 15, 'error_msg' => 'Access denied']])], false, 'vkcommunity.refused', ['reason' => 'Access denied (15)']];
        yield 'the limit of the pace' => [[new JsonMockResponse(['error' => ['error_code' => 6, 'error_msg' => 'Too many requests per second']])], true, 'vkcommunity.refused', ['reason' => 'Too many requests per second (6)']];
        yield 'the key of the post keeps it single' => [[new TransportException('no answer')], true, 'vkcommunity.unavailable', ['reason' => 'no answer']];
    }

    /**
     * @param list<MockResponse|\Throwable> $answers
     * @param array<string, string>         $values
     */
    #[DataProvider('refusals')]
    #[Group('ACMS-POST-0007')]
    #[Group('ACMS-POST-0013')]
    public function testRefusalNamesItsReason(array $answers, bool $again, string $phrase, array $values): void
    {
        $this->answer($answers);

        try {
            $this->publish();
            self::fail('the wall took the post');
        } catch (PostFailed $failure) {
            self::assertSame([$again, self::phrase($phrase, $values)], [$failure->again, $failure->reason->trans(self::service(TranslatorInterface::class))]);
        }
    }

    /** @param list<MockResponse|\Throwable> $answers */
    private function answer(array $answers): void
    {
        self::service(HttpAnswers::class)->respond(function (string $method, string $url, array $options) use (&$answers): MockResponse {
            parse_str(HttpAnswers::sent($options), $body);
            $this->sent[] = [$url, $options['headers'], $body];
            $answer = array_shift($answers) ?? self::fail(\sprintf('no answer for %s', $url));

            return $answer instanceof \Throwable ? throw $answer : $answer;
        });
    }

    private function publish(): ?string
    {
        return self::service(VkCommunity::class)->publish(new Credentials([VkCommunity::TOKEN => 'community-key']), new Post('Fence', 'Oak', 'https://site.example.org/1'), '5-1790000000');
    }
}
