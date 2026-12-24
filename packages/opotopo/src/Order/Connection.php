<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Order;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Account\Hostname;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Opotopo\Controller\EventController;
use Doctrine\ORM\EntityManagerInterface;
use Opotopo\SellerApi\Api\IdentityApi;
use Opotopo\SellerApi\Api\Model\ApiKeyWebhookRequestDto;
use Opotopo\SellerApi\Api\Model\ApiKeyWebhookResponseDto;
use Opotopo\SellerApi\ApiException;
use Opotopo\SellerApi\Problem;
use Opotopo\SellerApi\SellerApiClient;
use Psr\Http\Client\ClientExceptionInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

// ACMS-OTO-0014
final readonly class Connection
{
    private const ENDPOINT = 'opotopo.events.endpoint';
    private const SECRET = 'opotopo.events.secret';
    private const SINCE = 'opotopo.events.since';
    private const FAILURE = 'opotopo.events.failure';
    private const DENIED = 'denied';
    private const OVERLAP = '-1 hour';
    private const REPEATED = '-3 days';

    public function __construct(
        private Settings $settings,
        private Events $events,
        private Deliveries $deliveries,
        private EntityManagerInterface $em,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function secret(): string
    {
        return $this->settings->get(self::SECRET);
    }

    public function failure(): ?TranslatableInterface
    {
        $failure = $this->settings->get(self::FAILURE);

        return match ($failure) {
            '' => null,
            self::DENIED => t('opotopo.events.denied'),
            default => t('opotopo.events.failure', ['reason' => $failure]),
        };
    }

    // ACMS-OTO-0018
    public function failed(ApiException|ClientExceptionInterface $failure): void
    {
        $denied = $failure instanceof ApiException && Response::HTTP_FORBIDDEN === $failure->status();
        $this->settings->save(self::field(self::FAILURE), $denied ? self::DENIED : Problem::message($failure));
        $this->em->flush();
    }

    public function maintain(SellerApiClient $client): void
    {
        $started = now();
        $since = $this->settings->moment(self::SINCE);
        if (null === $since) {
            $this->since($since = $started);
        }

        $identity = new IdentityApi($client);
        $endpoint = $this->endpoint($identity);
        if ($endpoint->id !== $this->settings->get(self::ENDPOINT)) {
            $this->settings->save(self::field(self::SECRET, Type::Secret), $identity->webhookGetWebhookSecret($endpoint->id)->secret);
            $this->em->flush();
            $this->events->placed($client, $since);
            $this->settings->save(self::field(self::ENDPOINT), $endpoint->id);
        }

        $this->events->missed($client, $since);
        $this->settings->clear(self::field(self::FAILURE));
        $this->since($started->modify(self::OVERLAP));
        $this->deliveries->forget($started->modify(self::REPEATED));
    }

    private function endpoint(IdentityApi $identity): ApiKeyWebhookResponseDto
    {
        $address = $this->address();
        foreach ($identity->webhookGetWebhooks() as $webhook) {
            if ($address !== $webhook->url) {
                continue;
            }
            if (!$webhook->disabled && [] === array_diff(Events::TYPES, $webhook->events)) {
                return $webhook;
            }
            $identity->webhookDeleteWebhook($webhook->id);
        }

        return $identity->webhookCreateWebhook(new ApiKeyWebhookRequestDto(['url' => $address, 'events' => Events::TYPES]));
    }

    private function address(): string
    {
        $url = $this->urls->generate(EventController::ROUTE, referenceType: UrlGeneratorInterface::ABSOLUTE_URL);
        $host = (string) parse_url($url, \PHP_URL_HOST);

        return substr_replace($url, Hostname::ascii($host), (int) strpos($url, $host), \strlen($host));
    }

    private function since(\DateTimeImmutable $moment): void
    {
        $this->settings->stamp(self::field(self::SINCE), $moment);
        $this->em->flush();
    }

    private static function field(string $name, Type $type = Type::Text): Field
    {
        return new Field($name, t('opotopo.events.title'), $type);
    }
}
