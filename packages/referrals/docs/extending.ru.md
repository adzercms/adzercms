# Вознаграждение за приглашения

Страница для разработчика модуля, который благодарит пользователей за приглашённых друзей: бонусами, деньгами на баланс или днями подписки. В итоге в личном кабинете появится раздел «Приглашения» с вашими условиями, а сайт подскажет, кто пригласил нового клиента.

Модуль `adzercms/referrals` даёт каждому пользователю свою ссылку и запоминает, кто по ней зарегистрировался. Сам он ничего не начисляет: что и когда подарить, решает ваш модуль.

## Показать условия

Реализуйте `Reward`. Сайт найдёт класс сам, регистрировать его не нужно:

```php
namespace Acme\Gifts;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Referrals\Reward;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class GiftReward implements Reward
{
    public function __construct(private Gifts $gifts)
    {
    }

    public function terms(): ?TranslatableInterface
    {
        return $this->gifts->enabled() ? t('gifts.invite.terms') : null;
    }

    public function earned(User $inviter): TranslatableInterface
    {
        return t('gifts.count', ['count' => $this->gifts->count($inviter)]);
    }

    public function brought(User $inviter, array $invited): array
    {
        return array_map(
            static fn (int $count): TranslatableInterface => t('gifts.count', ['count' => $count]),
            $this->gifts->countByInvited($inviter, $invited),
        );
    }
}
```

`Gifts` здесь — ваш собственный сервис, который хранит выданные подарки.

- `terms()` — текст под ссылкой: что пользователь получит за друга. Пока владелец сайта выключил вознаграждение, верните `null`. Если условий не дал ни один модуль, раздел «Приглашения» скрыт
- `earned($inviter)` — сколько пользователь заработал всего, видно над списком приглашённых
- `brought($inviter, $invited)` — сколько принёс каждый из людей на открытой странице списка. Ключи массива — номера приглашённых пользователей. Тех, кто ничего не принёс, пропустите. Суммы получайте одним запросом на всю страницу

## Начислить вознаграждение

Когда приглашённый друг сделал то, за что вы благодарите, спросите у сервиса `Invites`, кто его пригласил:

```php
$inviter = $this->invites->inviter($friend);
if (null !== $inviter) {
    $this->gifts->give($inviter, $friend);
}
```

Метод `inviter()` вернёт `null`, если друг пришёл сам или запись пригласившего удалена.

Чтобы благодарить за покупки в магазине, подпишитесь на `SaleChanged`: событие приходит при оплате заказа и ещё раз при его отмене, тогда вознаграждение можно забрать. События заказа описаны на странице [«Расширение магазина»](https://github.com/adzercms/adzercms/blob/main/packages/shop/docs/extending.ru.md#события-заказа).
