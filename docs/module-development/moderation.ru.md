# Проверка того, что присылают клиенты

[English](moderation.md) | Русский

Это руководство для разработчиков модулей. Клиенты будут писать отзывы в личном кабинете, администратор — публиковать или отклонять каждый отзыв, клиент узнает решение и его причину, а посетители увидят только опубликованные отзывы. Так же проверяются объявления, фотографии, вопросы и всё остальное, что клиент присылает для показа всем.

Примеры продолжают модуль `Hours` из руководства [«Свой модуль»](../module-development.ru.md). Как сделать таблицу, форму и список в админке, рассказано на странице [«Настройки, таблицы и задания по расписанию»](data.ru.md), как написать клиенту — на странице [«Уведомления и боты»](notifications.ru.md).

В ядре уже есть состояния записи, кнопки «Опубликовать», «Отклонить» и «Снять», поле для причины и уведомление автора. От вашего модуля нужны сама запись, её страницы и тексты.

## 1. Опишите отзыв

У клиента один отзыв, и его можно переписать. Создайте файл `modules/hours/src/Entity/Review.php`:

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

У `Decision` четыре состояния. Новый отзыв ждёт решения. Администратор публикует его или отклоняет. Опубликованный отзыв позже можно снять. Для отклонённого и снятого решений больше нет, пока клиент не перепишет отзыв.

Методы интерфейса `Moderated`:

- `decisions()` возвращает решения, которые администратор может принять сейчас. Все решения для текущего состояния возвращает `Decision::next()`
- `submission()` возвращает то, что администратор видит, когда принимает решение. Если клиент перепишет отзыв, пока его окно открыто в админке, сайт не опубликует текст, которого администратор не читал: окно сообщит, что запись изменили. Перечислите здесь всё, что влияет на решение
- `decide()` сохраняет решение и причину. Ядро вызывает метод после своих проверок
- `decisionNotice()` описывает сообщение автору: кому, по какому поводу, о чём и с какими переменными для шаблонов. Переменную `reason` ядро добавляет само

Что происходит с отзывом после правки, решает ваш модуль. Здесь `rewrite()` возвращает отзыв на проверку, и до нового решения его на сайте нет. Если оставить отзыв опубликованным, клиент сможет получить одобрение вежливого текста и заменить его рекламой.

[Создайте миграцию](data.ru.md#2-создайте-таблицу) и опишите в ней таблицу. В имени класса стоит номер из имени вашего файла:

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

Репозиторий — `modules/hours/src/Repository/ReviewRepository.php`:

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

## 2. Примите отзыв

`modules/hours/src/Reviews.php` сохраняет отзыв и сообщает о нём администраторам:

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

Сколько бы раз клиент ни переписал отзыв за день, администраторы получат о нём одно уведомление.

Страница в личном кабинете — `modules/hours/src/Controller/ReviewController.php`:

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

Шаблон `modules/hours/templates/cabinet/review.html.twig` показывает над формой состояние отзыва и причину решения:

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

## 3. Дайте администратору принять решение

Список отзывов и окно с отзывом — `modules/hours/src/Controller/Admin/ReviewController.php`:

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

Остальное делает `Moderation::decide()`. Метод проверяет, что такое решение есть среди возвращённых `decisions()`, что у отказа и снятия есть причина и что отзыв не изменился с открытия окна. Потом он сохраняет решение и пишет автору. Если что-то не так, метод возвращает `Refusal`, и окно показывает причину.

Шаблон списка — `modules/hours/templates/admin/reviews.html.twig`:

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

И окно, `modules/hours/templates/admin/_review.html.twig`. Кнопки и поле для причины рисует шаблон ядра `@Core/moderation/_decide.html.twig`, передайте ему отзыв и адрес, на который уходит решение:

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

Добавьте обе страницы в меню в файле `modules/hours/src/HoursItems.php`. Число рядом с пунктом «Отзывы» показывает, сколько отзывов ждут решения:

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

Здесь два контроллера с одним именем, поэтому контроллер личного кабинета импортируйте под другим:

```php
use Acme\Hours\Controller\Admin\ReviewController;
use Acme\Hours\Controller\ReviewController as CustomerReviewController;
```

## 4. Напишите уведомления

Добавьте в [`HoursEvent`](notifications.ru.md#1-назовите-событие) два повода: новый отзыв — для администраторов, решение — для клиента:

```php
case ShortDay = 'hours.event.short_day';
case NewReview = 'hours.event.new_review';
case Decision = 'hours.event.decision';
```

и их шаблоны в метод `template()`:

```php
return match ($this) {
    self::ShortDay => '@Hours/notice/short_day',
    self::NewReview => '@Hours/notice/new_review',
    self::Decision => '@Hours/notice/decision',
};
```

Письмо о решении — `modules/hours/templates/notice/decision.html.twig`:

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

Короткий текст для мессенджеров и SMS — `modules/hours/templates/notice/decision.txt.twig`:

```twig
{{ 'hours.review.decided'|trans({decision: decision}) }}. {{ url('hours_review') }}
```

Письмо о новом отзыве — `modules/hours/templates/notice/new_review.html.twig`:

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

и его короткий текст — `modules/hours/templates/notice/new_review.txt.twig`:

```twig
{{ 'hours.event.new_review'|trans }}. {{ url('hours_admin_reviews') }}
```

## 5. Покажите опубликованные отзывы

В файле `modules/hours/src/Controller/HoursController.php` передайте отзывы странице сайта:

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

И выведите их в `modules/hours/templates/page.html.twig`:

```twig
{% for review in reviews %}<blockquote>{{ review.text|nl2br }}</blockquote>{% endfor %}
```

Тексты:

| Ключ | Текст |
|---|---|
| `hours.event.new_review` | Новый отзыв |
| `hours.event.decision` | Ваш отзыв проверен |
| `hours.review.title` | Отзыв |
| `hours.review.list` | Отзывы |
| `hours.review.text` | Текст |
| `hours.review.author` | Автор |
| `hours.review.state` | Состояние |
| `hours.review.send` | Отправить |
| `hours.review.open` | Открыть |
| `hours.review.empty` | Отзывов нет |
| `hours.review.sent` | Спасибо! Отзыв появится на сайте после проверки |
| `hours.review.unfilled` | Напишите отзыв, до {length} знаков |
| `hours.review.decided` | Ваш отзыв: {decision} |

## 6. Попробуйте

1. Откройте в личном кабинете «Отзыв», напишите «Приветливые сотрудники» и отправьте. На странице появится «Ждёт решения», а в меню админки рядом с пунктом «Отзывы» — единица. На `http://127.0.0.1:8080/hours` отзыва ещё нет.
2. В админке откройте «Отзывы» и нажмите «Открыть» в строке отзыва. Введите в поле «Причина отказа» текст «Напишите, что понравилось» и нажмите «Отклонить». Клиент получит причину письмом и увидит её на странице «Отзыв» над формой.
3. Отправьте отзыв снова: «Приветливые сотрудники, работают допоздна» — и нажмите в админке «Опубликовать». Отзыв появится на странице сайта. В окне отзыва теперь кнопка «Снять», она тоже требует причину.

То же проверяет тест `modules/hours/tests/ReviewTest.php`:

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

`openedAt()` открывает окно и берёт из него отметку, по которой сайт замечает, что отзыв изменился. Без этой отметки решение не сохранится.

## Узнайте о решении в другом модуле

Допустим, модуль лояльности начисляет автору бонусы за опубликованный отзыв. После каждого решения ядро отправляет событие `AdzerCMS\Core\Moderation\Decided`. Слушайте его, как любое событие Symfony, методом с атрибутом `#[AsEventListener]`. `$event->subject` — запись уже с новым состоянием. Событие приходит о записях всех модулей, поэтому сначала проверьте, что `subject` — это `Review`, а его `getDecision()` возвращает `Decision::Published`.

Бонусы сохраняются в одной транзакции с решением. Если ваш метод бросит исключение, отзыв останется в прежнем состоянии, и автору никто не напишет.

## Публикуйте по-своему

Иногда кнопка «Опубликовать» не нужна. Например, вопрос клиента появляется на сайте вместе с ответом компании. Тогда не предлагайте публикацию, пока вопрос ждёт ответа: верните из `decisions()` значение `Decision::Pending === $this->decision ? [Decision::Rejected] : $this->decision->next()`. В окне останется только кнопка «Отклонить».

Когда администратор сохранит ответ в вашей форме, вызовите `decide(Decision::Published)` записи сами. В этом случае ядро не отправляет событие `Decided` и не пишет автору: отправьте ответ через [`Notifier`](notifications.ru.md#выберите-кому-отправить).
