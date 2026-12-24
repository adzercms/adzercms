<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Order;

use AdzerCMS\Contracts\Refusal;
use Opotopo\SellerApi\Api\Model\DispatchFulfillmentRequestDto;
use Opotopo\SellerApi\Api\Model\FulfillmentItemDto;
use Opotopo\SellerApi\Api\Model\FulfillmentResponseDto;
use Opotopo\SellerApi\Orders\DispatchForm;
use Opotopo\SellerApi\Orders\InvalidPlace;
use Opotopo\SellerApi\Orders\MissingTrackingNumber;
use Symfony\Component\HttpFoundation\InputBag;

use function Symfony\Component\Translation\t;

// ACMS-OTO-0024
final readonly class Dispatch
{
    public const ADD = 'add';
    public const PACKAGE = 'package';
    public const MEASURED = 'measured';
    public const PLACES = 'places';

    private const GRAMS = 1000;

    /**
     * @param array<string, string>                                                   $fields
     * @param list<array{sizes: array<string, string>, lines: array<string, string>}> $places
     * @param list<FulfillmentItemDto>                                                $lines
     */
    private function __construct(public array $fields, public array $places, public array $lines, public bool $tracked)
    {
    }

    public static function of(FulfillmentResponseDto $fulfillment): self
    {
        $lines = array_values(array_filter($fulfillment->items, static fn (FulfillmentItemDto $line): bool => null === $line->revokedAt));

        return new self(
            ['carrierName' => (string) $fulfillment->carrierName, 'trackingNumber' => (string) $fulfillment->trackingNumber],
            [['sizes' => [], 'lines' => array_column(array_map(static fn (FulfillmentItemDto $line): array => [$line->id, (string) $line->quantity], $lines), 1, 0)]],
            $lines,
            $fulfillment->trackingRequired,
        );
    }

    /** @param InputBag<string> $input */
    public function sent(InputBag $input): self
    {
        $fields = [];
        foreach ([...DispatchForm::TRACKING, DispatchForm::DROP_OFF_POINT, self::PACKAGE] as $name) {
            $fields[$name] = $input->getString($name);
        }
        $places = array_map(static fn (mixed $place): array => [
            'sizes' => self::texts(\is_array($place) ? $place : []),
            'lines' => self::texts(\is_array($place) ? $place[DispatchForm::LINES] ?? null : null),
        ], array_values($input->all(self::PLACES)));
        if ($input->has(self::ADD)) {
            $places[] = ['sizes' => [], 'lines' => []];
        }

        return new self($fields, $places ?: $this->places, $this->lines, $this->tracked);
    }

    public function request(FulfillmentResponseDto $fulfillment): DispatchFulfillmentRequestDto|Refusal
    {
        $places = array_map(static fn (array $place): array => $place['sizes'] + [DispatchForm::LINES => $place['lines']], $this->places);
        try {
            return DispatchForm::request(
                $fulfillment,
                $this->fields,
                self::MEASURED === $this->fields[self::PACKAGE] ? $places : [],
                static fn (float $kilograms): float => $kilograms * self::GRAMS,
                static fn (float $centimeters): float => $centimeters,
            );
        } catch (InvalidPlace $place) {
            return new Refusal(t('opotopo.dispatch.unmeasured', ['number' => $place->number]));
        } catch (MissingTrackingNumber) {
            return new Refusal(t('opotopo.dispatch.untracked'));
        }
    }

    /** @return array<string, string> */
    private static function texts(mixed $sent): array
    {
        $texts = [];
        foreach (\is_array($sent) ? $sent : [] as $name => $text) {
            if (\is_string($text)) {
                $texts[(string) $name] = $text;
            }
        }

        return $texts;
    }
}
