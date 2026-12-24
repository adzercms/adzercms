# Check what customers send before it's published

English | [Русский](moderation.ru.md)

This guide is for module developers. Customers will write reviews in the account area, the administrator will publish or reject each of them, the customer will learn the decision and its reason, and visitors will see only the published reviews. Listings, photos, questions and anything else a customer sends for everyone to see are checked the same way.

The examples continue the `Hours` module from [Writing a module](../module-development.md). How to create a table, a form and a list in the admin panel is explained in [Settings, tables and scheduled tasks](data.md), how to write to a customer, in [Notifications and bots](notifications.md).

The core has the states of a record, the buttons "Publish", "Reject" and "Withdraw", the field for the reason and the notification of the author. Your module has the record itself, its pages and the texts.

## 1. Describe the review

A customer has one review and can rewrite it. Create `modules/hours/src/Entity/Review.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Entity;

use Acme\Hours\HoursEvent;
use Acme\Hours\Repository\ReviewRepository;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Moderation\Decision;
use AdzerCMS\Core\Moderation\DecisionNotice;
use AdzerCMS\Core\Moderation\Moderated;
use AdzerCMS\Core\Ui\Stored;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ReviewRepository::class)]
#[ORM\Table(name: 'hours_review')]
#[ORM\UniqueConstraint(name: 'uniq_hours_review_author', columns: ['author_id'])]
class Review implements Moderated
{
    public const TEXT = 2000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16, enumType: Decision::class)]
    private Decision $decision = Decision::Pending;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reason = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $author,
        #[ORM\Column(type: Types::TEXT)]
        private string $text,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAuthor(): User
    {
        return $this->author;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function rewrite(string $text): void
    {
        $this->text = $text;
        $this->decide(Decision::Pending);
    }

    public function getDecision(): Decision
    {
        return $this->decision;
    }

    public function decisions(): array
    {
        return $this->decision->next();
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function submission(): Stored
    {
        return new Stored('hours_review/'.$this->id, [$this->text, $this->decision, $this->reason]);
    }

    public function decide(Decision $decision, ?string $reason = null): void
    {
        $this->decision = $decision;
        $this->reason = $reason;
    }

    public function decisionNotice(): DecisionNotice
    {
        return new DecisionNotice($this->author, HoursEvent::Decision, 'hours review '.$this->id, ['decision' => $this->decision->label()]);
    }
}
```

`Decision` has four states. A new review waits for a decision. The administrator publishes or rejects it. A published review can be withdrawn later. A rejected or withdrawn one gets no more decisions until the customer rewrites it.

The methods of the `Moderated` interface:

- `decisions()` returns the decisions the administrator can take now. `Decision::next()` returns all of them for the current state
- `submission()` returns what the administrator sees when making the decision. If the customer rewrites the review while its window is open in the admin panel, the site doesn't publish the text the administrator hasn't read: the window says that the record was changed. Put in it everything that affects the decision
- `decide()` saves the decision and the reason. The core calls it after its own checks
- `decisionNotice()` describes the message to the author: who gets it, on what occasion, about what and with which variables for the templates. The core adds the `reason` variable itself

What happens to a review after an edit is up to your module. Here `rewrite()` returns it to the queue, and until the new decision the review isn't on the site. If you left it published, a customer could get approval for a polite text and replace it with an advertisement.

[Generate a migration](data.md#2-create-the-table) and describe the table in it. The name of the class has the number from the name of your file:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224120245 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $reviews = Table::editor()
            ->setUnquotedName('hours_review')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('author_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('text')->setTypeName(Types::TEXT)->create(),
                Column::editor()->setUnquotedName('decision')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('reason')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(Index::editor()->setUnquotedName('uniq_hours_review_author')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('author_id')->create())
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_hours_review_author')
                    ->setUnquotedReferencingColumnNames('author_id')
                    ->setUnquotedReferencedTableName('users')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTableSQL($reviews) as $sql) {
            $this->addSql($sql);
        }
    }
}
```

The repository, `modules/hours/src/Repository/ReviewRepository.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Repository;

use Acme\Hours\Entity\Review;
use AdzerCMS\Core\Moderation\Decision;
use AdzerCMS\Core\Ui\Table;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Review> */
class ReviewRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Review::class);
    }

    /** @return list<Review> */
    public function listing(Table $table): array
    {
        $builder = $this->createQueryBuilder('r')->join('r.author', 'u')->addSelect('u');
        $table->apply($builder);

        return $table->paginate($builder->addOrderBy('r.id', 'DESC')->getQuery());
    }

    /** @return list<Review> */
    public function published(): array
    {
        return $this->findBy(['decision' => Decision::Published], ['id' => 'DESC'], 10);
    }

    public function pending(): int
    {
        return $this->count(['decision' => Decision::Pending]);
    }
}
```

## 2. Accept the review

`modules/hours/src/Reviews.php` saves the review and tells the administrators about it:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Entity\Review;
use Acme\Hours\Repository\ReviewRepository;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\Translation\t;

final readonly class Reviews
{
    public function __construct(
        private ReviewRepository $reviews,
        private EntityManagerInterface $em,
        private Notifier $notifier,
        private UserRepository $users,
    ) {
    }

    public function of(User $author): ?Review
    {
        return $this->reviews->findOneBy(['author' => $author]);
    }

    public function save(User $author, string $text): ?Refusal
    {
        $text = trim($text);
        if ('' === $text || mb_strlen($text) > Review::TEXT) {
            return new Refusal(t('hours.review.unfilled', ['length' => Review::TEXT]));
        }

        $review = $this->of($author);
        if (null === $review) {
            $review = new Review($author, $text);
            $this->em->persist($review);
        } else {
            $review->rewrite($text);
        }
        $this->em->flush();
        $this->notifier->each($this->users->admins(), HoursEvent::NewReview, ['review' => $review], 'hours review '.$review->getId());

        return null;
    }
}
```

However many times a customer rewrites the review during a day, the administrators get one notification about it.

The page in the account area is `modules/hours/src/Controller/ReviewController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Controller;

use Acme\Hours\Reviews;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/cabinet/hours/review')]
#[IsGranted(Role::USER)]
final class ReviewController extends AbstractController
{
    public const PAGE = 'hours_review';

    #[Route('', name: self::PAGE, methods: ['GET', 'POST'])]
    public function page(#[CurrentUser] User $user, Request $request, Reviews $reviews): Response
    {
        $refusal = null;
        if ($request->isMethod('POST')) {
            $refusal = $reviews->save($user, $request->request->getString('text'));
            if (null === $refusal) {
                $this->addFlash('success', t('hours.review.sent'));

                return $this->redirectToRoute(self::PAGE);
            }
        }

        $review = $reviews->of($user);

        return $this->render('@Hours/cabinet/review.html.twig', [
            'review' => $review,
            'text' => $request->request->getString('text', $review?->getText() ?? ''),
            'refusal' => $refusal,
        ]);
    }
}
```

The template `modules/hours/templates/cabinet/review.html.twig` shows the state of the review and the reason of the decision above the form:

```twig
{% extends '@Theme/panel.html.twig' %}
{% import '@Theme/_refusal.html.twig' as refusals %}

{% block title %}{{ 'hours.review.title'|trans }}{% endblock %}

{% block page %}
{% if review %}<p>{{ badge(review.decision) }} {{ review.reason }}</p>{% endif %}
{% if refusal %}{{ refusals.reason(refusal) }}{% endif %}
<form method="post">
    {{ csrf_field() }}
    <label>{{ 'hours.review.text'|trans }}
        <textarea name="text" rows="5" maxlength="{{ constant('Acme\\Hours\\Entity\\Review::TEXT') }}" required>{{ text }}</textarea>
    </label>
    <button type="submit">{{ 'hours.review.send'|trans }}</button>
</form>
{% endblock %}
```

## 3. Give the administrator the decision

The list of reviews and the window with a review are `modules/hours/src/Controller/Admin/ReviewController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Controller\Admin;

use Acme\Hours\Entity\Review;
use Acme\Hours\Repository\ReviewRepository;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Moderation\Decision;
use AdzerCMS\Core\Moderation\Moderation;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\Table;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/admin/hours/reviews')]
#[IsGranted(Role::ADMIN)]
final class ReviewController extends AbstractController
{
    public const LIST = 'hours_admin_reviews';

    #[Route('', name: self::LIST, methods: ['GET'])]
    public function list(Request $request, ReviewRepository $reviews): Response
    {
        $table = Table::of($request, self::LIST, [
            Column::of('text', t('hours.review.text'), 'r.text'),
            Column::of('author', t('hours.review.author'), 'r.author'),
            Column::of('decision', t('hours.review.state'), 'r.decision'),
            Column::plain('actions'),
        ], 'decision', t('hours.review.empty'), filters: [
            Filter::cases('decision', t('hours.review.state'), Decision::cases())->on('r.decision'),
        ]);

        return $this->render('@Hours/admin/reviews.html.twig', ['table' => $table, 'rows' => $reviews->listing($table)]);
    }

    #[Route('/{id}', name: 'hours_admin_review', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function open(Review $review): Response
    {
        return $this->window($review, null);
    }

    #[Route('/{id}/decide', name: 'hours_admin_review_decide', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function decide(Review $review, Request $request, Moderation $moderation): Response
    {
        $form = $request->request;
        $refusal = $moderation->decide($review, Decision::tryFrom($form->getString(Moderation::DECISION)), $form->getString(Moderation::REASON));
        if (null !== $refusal) {
            return $this->window($review, $refusal);
        }

        $this->addFlash('success', $review->getDecision()->label());

        return Fragment::go($this->generateUrl(self::LIST));
    }

    private function window(Review $review, ?Refusal $refusal): Response
    {
        return $this->render('@Hours/admin/_review.html.twig', ['review' => $review, 'refusal' => $refusal]);
    }
}
```

`Moderation::decide()` does the rest. It checks that this decision is among those returned by `decisions()`, that a rejection or a withdrawal has a reason and that the review hasn't changed since the window was opened. Then it saves the decision and writes to the author. If something is wrong, it returns a `Refusal`, and the window shows the reason.

The template of the list is `modules/hours/templates/admin/reviews.html.twig`:

```twig
{% extends '@Theme/panel.html.twig' %}

{% block title %}{{ 'hours.review.list'|trans }}{% endblock %}

{% block page %}
{% embed '@Theme/_table.html.twig' %}
    {% block row %}
        <tr>
            <td>{{ row.text|slice(0, 100) }}</td>
            <td>{% include '@Theme/_user.html.twig' with {user: row.author} only %}</td>
            <td>{{ badge(row.decision) }}</td>
            {% include '@Theme/_row_actions.html.twig' with {dialogs: [{record: path('hours_admin_review', {id: row.id}), label: 'hours.review.open'}]} %}
        </tr>
    {% endblock %}
{% endembed %}
{% endblock %}
```

And the window, `modules/hours/templates/admin/_review.html.twig`. The core draws the buttons and the field for the reason with `@Core/moderation/_decide.html.twig`, pass it the review and the address of the decision:

```twig
{% import '@Theme/_refusal.html.twig' as refusals %}

{% include '@Theme/_modal_header.html.twig' with {title: 'hours.review.title'|trans} only %}

<div class="modal-body">
    {% if refusal %}{{ refusals.reason(refusal) }}{% endif %}
    <p>{{ badge(review.decision) }} {{ review.reason }}</p>
    <p>{{ review.text|nl2br }}</p>
    {% include '@Core/moderation/_decide.html.twig' with {subject: review, action: path('hours_admin_review_decide', {id: review.id})} only %}
</div>
```

Add both pages to the menus in `modules/hours/src/HoursItems.php`. The number next to "Reviews" tells how many of them wait for a decision:

```php
public function __construct(private ReviewRepository $reviews)
{
}

public function items(Area $area): array
{
    return match ($area) {
        Area::Admin => [
            new MenuItem(DayOffController::PAGE, t('hours.title'), 350),
            new MenuItem(ShortDayController::LIST, t('hours.short_day.title'), 351),
            new MenuItem(ReviewController::LIST, t('hours.review.list'), 352, count: $this->reviews->pending()),
        ],
        Area::Cabinet => [
            new MenuItem(CabinetController::PAGE, t('hours.title'), 650, icon: 'pin', short: t('hours.menu.short')),
            new MenuItem(CustomerReviewController::PAGE, t('hours.review.title'), 651),
        ],
    };
}
```

There are two controllers with the same name here, so import the one from the account area under another name:

```php
use Acme\Hours\Controller\Admin\ReviewController;
use Acme\Hours\Controller\ReviewController as CustomerReviewController;
```

## 4. Write the notifications

Add two occasions to [`HoursEvent`](notifications.md#1-name-the-event), a new review for the administrators and a decision for the customer:

```php
case ShortDay = 'hours.event.short_day';
case NewReview = 'hours.event.new_review';
case Decision = 'hours.event.decision';
```

and their templates to the `template()` method:

```php
return match ($this) {
    self::ShortDay => '@Hours/notice/short_day',
    self::NewReview => '@Hours/notice/new_review',
    self::Decision => '@Hours/notice/decision',
};
```

The email about a decision is `modules/hours/templates/notice/decision.html.twig`:

```twig
{% extends '@Core/notice/_layout.html.twig' %}
{% import '@Core/notice/_macros.html.twig' as mail %}

{% block subject %}{{ brand.title }}: {{ 'hours.event.decision'|trans }}{% endblock %}

{% block text %}
{{ 'hours.review.decided'|trans({decision: decision}) }}
{{ reason }}
{{ url('hours_review') }}
{% endblock %}

{% block content %}
<h2>{{ 'hours.review.decided'|trans({decision: decision}) }}</h2>
{% if reason %}<p class="message">{{ reason }}</p>{% endif %}
{{ mail.button(url('hours_review'), 'hours.review.open'|trans) }}
{% endblock %}
```

The short text for messengers and SMS is `modules/hours/templates/notice/decision.txt.twig`:

```twig
{{ 'hours.review.decided'|trans({decision: decision}) }}. {{ url('hours_review') }}
```

The email about a new review is `modules/hours/templates/notice/new_review.html.twig`:

```twig
{% extends '@Core/notice/_layout.html.twig' %}
{% import '@Core/notice/_macros.html.twig' as mail %}

{% block subject %}{{ brand.title }}: {{ 'hours.event.new_review'|trans }}{% endblock %}

{% block text %}
{{ review.text }}
{{ url('hours_admin_reviews') }}
{% endblock %}

{% block content %}
<h2>{{ 'hours.event.new_review'|trans }}</h2>
<p class="message">{{ review.text }}</p>
{{ mail.button(url('hours_admin_reviews'), 'hours.review.open'|trans) }}
{% endblock %}
```

and its short text is `modules/hours/templates/notice/new_review.txt.twig`:

```twig
{{ 'hours.event.new_review'|trans }}. {{ url('hours_admin_reviews') }}
```

## 5. Show the published reviews

In `modules/hours/src/Controller/HoursController.php`, pass the reviews to the page of the site:

```php
public function page(HoursSettings $settings, ShortDayRepository $days, ReviewRepository $reviews): Response
{
    return $this->render('@Hours/page.html.twig', [
        'hours' => $settings,
        'short_days' => $days->upcoming(),
        'reviews' => $reviews->published(),
    ]);
}
```

And show them in `modules/hours/templates/page.html.twig`:

```twig
{% for review in reviews %}<blockquote>{{ review.text|nl2br }}</blockquote>{% endfor %}
```

The texts:

| Key | Text |
|---|---|
| `hours.event.new_review` | New review |
| `hours.event.decision` | Your review has been checked |
| `hours.review.title` | Review |
| `hours.review.list` | Reviews |
| `hours.review.text` | Text |
| `hours.review.author` | Author |
| `hours.review.state` | State |
| `hours.review.send` | Send |
| `hours.review.open` | Open |
| `hours.review.empty` | There are no reviews |
| `hours.review.sent` | Thank you! The review will appear on the site after a check |
| `hours.review.unfilled` | Write the review, up to {length} characters |
| `hours.review.decided` | Your review: {decision} |

## 6. Try it

1. Open "Review" in the account area, write "Friendly staff" and send it. The page shows "Waits for a decision", and the menu of the admin panel shows 1 next to "Reviews". The review isn't on `http://127.0.0.1:8080/hours` yet.
2. In the admin panel open "Reviews" and press "Open" in the row. Enter "Write what you liked" in the "Reason of the rejection" field and press "Reject". The customer gets the reason by email and sees it on the "Review" page above the form.
3. Send the review again as "Friendly staff, open late" and press "Publish" in the admin panel. The review appears on the page of the site. The window now has the "Withdraw" button, it also asks for a reason.

Test the same with `modules/hours/tests/ReviewTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\Repository\ReviewRepository;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SchemaTestCase;

final class ReviewTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Delivery;

    private User $customer;
    private User $manager;
    private int $review;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure(self::MAIL);
        $this->manager = $this->admin();
        $this->customer = $this->record('79991112233', 'anna@company.example');
        $this->client->loginUser($this->customer);
        $this->post('/cabinet/hours/review', ['text' => 'Friendly staff']);
        [$review] = self::service(ReviewRepository::class)->findAll();
        $this->review = (int) $review->getId();
    }

    public function testReviewIsOnTheSiteAfterTheAdministratorPublishesIt(): void
    {
        self::assertStringNotContainsString('Friendly staff', $this->arrive('/hours')->text());

        $this->decide(['decision' => 'published']);
        self::assertSame('Published', self::cell($this->arrive('/admin/hours/reviews'), 'Friendly staff', 'State')->text());

        self::assertStringContainsString('Friendly staff', $this->arrive('/hours')->text());
    }

    public function testCustomerLearnsTheReasonAndSendsTheReviewAgain(): void
    {
        $this->decide(['decision' => 'rejected', 'reason' => 'Write what you liked']);
        self::assertStringContainsString('Write what you liked', $this->letterText());

        $this->client->loginUser($this->customer);
        $this->post('/cabinet/hours/review', ['text' => 'Friendly staff, open late']);

        self::assertSame(1, self::service(ReviewRepository::class)->pending());
    }

    /** @param array<string, string> $decision */
    private function decide(array $decision): void
    {
        $this->client->loginUser($this->manager);
        $this->post('/admin/hours/reviews/'.$this->review.'/decide', $decision + $this->openedAt('/admin/hours/reviews/'.$this->review));
    }
}
```

`openedAt()` opens the window and takes from it the mark by which the site notices that the review has changed. Without the mark the decision isn't saved.

## Act on a decision in another module

Suppose a loyalty module gives the author bonuses for a published review. After each decision the core sends the `AdzerCMS\Core\Moderation\Decided` event. Listen to it like to any Symfony event, with a method marked `#[AsEventListener]`. `$event->subject` is the record with its new state. The event comes for the records of all modules, so first check that `subject` is a `Review` and that its `getDecision()` returns `Decision::Published`.

The bonuses are saved in one transaction with the decision. If your method throws an exception, the review stays as it was and nobody writes to the author.

## Publish in another way

Sometimes the "Publish" button isn't needed. For example, a question of a customer appears on the site together with the answer of the company. Then don't offer publishing while the question waits for the answer: return `Decision::Pending === $this->decision ? [Decision::Rejected] : $this->decision->next()` from `decisions()`. The window keeps only the "Reject" button.

When the administrator saves the answer in your own form, call `decide(Decision::Published)` of the record yourself. In this case the core doesn't send the `Decided` event and doesn't write to the author: send the answer with [`Notifier`](notifications.md#choose-who-gets-the-notification).
