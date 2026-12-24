# Reward invitations

This page is for the developer of a module that rewards users for the friends they invite: with bonuses, money on the balance or days of a subscription. In the end the Invites section appears in the account area with your terms, and the site tells who has invited a new customer.

The `adzercms/referrals` module gives every user a link of their own and remembers who has signed up by it. It doesn't give rewards itself: your module decides what to give and when.

## Show the terms

Implement `Reward`. The site finds the class on its own, no registration is needed:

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

`Gifts` here is a service of your own that keeps the gifts given.

- `terms()` — the text under the link: what the user gets for a friend. Return `null` while the owner of the site has turned the reward off. If no module gives the terms, the Invites section is hidden
- `earned($inviter)` — how much the user has earned in all, shown above the list of the invited people
- `brought($inviter, $invited)` — how much each of the people on the open page of the list has brought. The keys of the array are the IDs of the invited users. Leave out those who have brought nothing. Get the sums with one query for the whole page

## Give the reward

When the invited friend does what you reward for, ask the `Invites` service who has invited them:

```php
$inviter = $this->invites->inviter($friend);
if (null !== $inviter) {
    $this->gifts->give($inviter, $friend);
}
```

`inviter()` returns `null` if the friend has come on their own or the inviter's account has been deleted.

To reward purchases in the shop, listen to `SaleChanged`: it comes when an order is paid and once more when it is cancelled, so you can take the reward back. The [Extending the shop](https://github.com/adzercms/adzercms/blob/main/packages/shop/docs/extending.md#order-events) page describes the order events.
