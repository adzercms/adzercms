<?php

declare(strict_types=1);

namespace AdzerCMS\Leads\Tests;

use AdzerCMS\Core\Account\Consents;
use AdzerCMS\Core\Account\RestrictionTerm;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Account\Status;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Captcha\Fixture\Ward\WardCaptcha;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\PublicForm;
use AdzerCMS\Leads\Entity\Lead;
use AdzerCMS\Leads\Entity\LeadAttachment;
use AdzerCMS\Leads\Intake;
use AdzerCMS\Leads\LeadSettings;
use AdzerCMS\Leads\LeadsEvent;
use AdzerCMS\Leads\Repository\LeadRepository;
use AdzerCMS\Leads\Repository\StageRepository;
use AdzerCMS\Leads\StageGroup;
use AdzerCMS\Leads\Tests\Fixture\ItemSubject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Twig\Environment;

final class WindowTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Delivery;

    private const WINDOW = '/lead';
    private const PAGE = '/fixture/frame?view=card';
    private const POLICY = 'https://site.test/privacy';
    private const TOPIC = 'Кран КС-45717';

    #[Group('ACMS-CORE-1336')]
    #[Group('ACMS-US-0003')]
    public function testRestrictedUserSendsNoRequest(): void
    {
        $user = $this->record('79990000001')->restrict(RestrictionTerm::Endless);
        $this->em->flush();
        $this->client->loginUser($user);

        $window = $this->take([Intake::PHONE => '79990000005']);
        self::assertSame(self::phrase('core.restriction.refusal.endless'), $window->filter('.flash-error')->text());
        self::assertNull(self::service(LeadRepository::class)->findOneBy(['phone' => '79990000005']));
    }

    #[Group('ACMS-LEAD-0009')]
    #[Group('ACMS-UI-0140')]
    #[Group('ACMS-US-0040')]
    public function testWindowOpensOverAnyPageWithTopicAndSubjectFieldsOfItsOpener(): void
    {
        $this->configure([Consents::PRIVACY_URL => self::POLICY]);

        $general = $this->fragment(self::WINDOW, self::PAGE);
        self::assertSame(self::phrase('leads.window.title'), trim($general->filter('.modal-header h2')->text()));
        self::assertCount(0, $general->filter('input[name="'.ItemSubject::FIELD.'"]'));
        self::assertSame(self::POLICY, $general->filter('form p.hint a')->attr('href'), 'the policy link goes under the send button');

        $item = $this->fragment(self::WINDOW.'?'.http_build_query([Intake::TOPIC => self::TOPIC, ItemSubject::FIELD => '1']), self::PAGE);
        self::assertSame(self::TOPIC, trim($item->filter('.modal-header h2')->text()));
        self::assertSame(self::TOPIC, $item->filter('input[name="'.Intake::TOPIC.'"]')->attr('value'));
        self::assertCount(1, $item->filter('input[name="'.ItemSubject::FIELD.'"]'));

        $this->client->loginUser($this->record('79990000001'));
        self::assertSame(self::WINDOW, $this->client->request('GET', self::PAGE)->filter('dialog#lead')->attr('data-window'), 'the window waits at the end of any page');
    }

    #[Group('ACMS-LEAD-0004')]
    #[Group('ACMS-LEAD-0008')]
    #[Group('ACMS-LEAD-0010')]
    #[Group('ACMS-LEAD-0022')]
    #[Group('ACMS-CORE-1275')]
    #[Group('ACMS-US-0040')]
    public function testAcceptedLeadGoesToFirstNewStageWithItsPageContactsAndSubjectAmount(): void
    {
        $first = self::service(StageRepository::class)->first(StageGroup::Fresh);
        $this->client->loginUser($this->record('79990000001'));
        $this->client->request('GET', self::PAGE.'&utm_source=yandex&utm_campaign=708097471&yclid=4504935055255666687');

        self::assertTaken($this->take([Intake::TOPIC => self::TOPIC, ItemSubject::FIELD => '1', Intake::NAME => 'Анна', Intake::PHONE => '(999) 000-00-02', Intake::EMAIL => 'Anna@Site.Test', Intake::MESSAGE => 'Нужен на неделю']));

        $lead = self::service(LeadRepository::class)->findOneBy([]) ?? self::fail('the lead is not filed');
        self::assertSame(
            [$first->getId(), self::TOPIC, 'Анна', '79990000002', 'anna@site.test', 'Нужен на неделю', '/fixture/frame', ItemSubject::PRICE],
            [$lead->getStage()->getId(), $lead->getTopic(), $lead->getName(), $lead->getPhone(), $lead->getEmail(), $lead->getMessage(), $lead->getPage(), $lead->getAmount()],
        );
        self::assertSame(['yandex', '708097471', '4504935055255666687'], [$lead->getOrigin()->getSource(), $lead->getOrigin()->getCampaign(), $lead->getOrigin()->getClick()], 'the lead keeps the marks of the visit');
        self::assertSame([$lead->getId()], array_map(static fn (Lead $attached): ?int => $attached->getId(), self::service(ItemSubject::class)->attached));
    }

    #[Group('ACMS-LEAD-0013')]
    #[Group('ACMS-US-0040')]
    public function testNewLeadNotifiesActiveAdministratorsWithItsFieldsAndPageLink(): void
    {
        $this->configure(self::MAIL);
        $admin = $this->record('79990000011', 'admin@site.test')->setRole(Role::Admin);
        $this->record('79990000012', 'archived@site.test')->setRole(Role::Admin)->setStatus(Status::Archived);
        $this->record('79990000013', 'member@site.test');
        $this->em->flush();

        $this->take([Intake::TOPIC => self::TOPIC, ItemSubject::FIELD => '1', Intake::NAME => 'Анна', Intake::PHONE => '79990000002', Intake::MESSAGE => 'Нужен на неделю']);
        $this->take([Intake::NAME => 'Борис', Intake::EMAIL => 'boris@site.test']);

        $leads = self::service(LeadRepository::class)->findBy([], ['id' => 'ASC']);
        $notices = self::service(NoticeRepository::class)->findBy(['event' => LeadsEvent::NewLead->key()], ['id' => 'ASC']);
        self::assertSame(['admin@site.test', 'admin@site.test'], array_map(static fn (Notice $notice): string => $notice->getRecipient(), $notices), 'each lead reaches the active administrators only');
        self::assertSame($admin->getId(), $notices[0]->getUser()?->getId());
        foreach ([self::TOPIC, 'Анна', '+7 999 000-00-02', 'Нужен на неделю', ItemSubject::LABEL.': '.ItemSubject::PRICE, 'http://localhost/admin/leads/'.$leads[0]->getId()] as $field) {
            self::assertStringContainsString($field, $notices[0]->getBody());
        }
        self::assertStringContainsString('/admin/leads/'.$leads[1]->getId(), $notices[1]->getBody());

        $message = self::service(Environment::class)->render(LeadsEvent::NewLead->template().'.txt.twig', ['lead' => $leads[0]]);
        self::assertStringContainsString(self::TOPIC, $message);
        self::assertStringContainsString('/admin/leads/'.$leads[0]->getId(), $message);
        foreach (['Анна', '79990000002', 'Нужен на неделю'] as $personal) {
            self::assertStringNotContainsString($personal, $message, 'a messenger or phone message carries no personal data of the lead');
        }
    }

    /** @param array<string, string> $fields */
    #[Group('ACMS-LEAD-0008')]
    #[Group('ACMS-LEAD-0010')]
    #[Group('ACMS-US-0040')]
    #[DataProvider('refusals')]
    public function testRefusedLeadKeepsInputWithReasonsBesideFields(array $fields, bool $sold, string $field, string $reason): void
    {
        self::service(ItemSubject::class)->sold = $sold;

        $window = $this->take($fields + [Intake::NAME => 'Анна', Intake::MESSAGE => 'Нужен на неделю']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(self::phrase($reason), Intake::FORM === $field ? trim($window->filter('.flash-error')->text()) : self::refusal($window, $field));
        self::assertSame('Анна', $window->filter('input[name="'.Intake::NAME.'"]')->attr('value'));
        self::assertSame('Нужен на неделю', trim($window->filter('textarea[name="'.Intake::MESSAGE.'"]')->text()));
        self::assertSame(0, self::service(LeadRepository::class)->count([]));
    }

    /** @return iterable<string, array{array<string, string>, bool, string, string}> */
    public static function refusals(): iterable
    {
        yield 'no contact' => [[], false, Intake::PHONE, 'leads.refusal.contact'];
        yield 'unknown phone' => [[Intake::PHONE => '12345'], false, Intake::PHONE, 'leads.refusal.phone'];
        yield 'unknown email' => [[Intake::PHONE => '79990000002', Intake::EMAIL => 'anna@'], false, Intake::EMAIL, 'leads.refusal.email'];
        yield 'subject refusal' => [[Intake::PHONE => '79990000002', ItemSubject::FIELD => '1'], true, Intake::FORM, ItemSubject::SOLD];
    }

    #[Group('ACMS-LEAD-0010')]
    #[Group('ACMS-UI-0140')]
    #[Group('ACMS-US-0040')]
    public function testFilledTrapIsAcceptedWithoutLead(): void
    {
        self::assertTaken($this->take([Intake::PHONE => '79990000002', PublicForm::TRAP => 'https://spam.test']));
        self::assertSame(0, self::service(LeadRepository::class)->count([]));
    }

    #[Group('ACMS-UI-0067')]
    #[Group('ACMS-US-0040')]
    public function testRepeatedSendIsAcceptedWithoutSecondLead(): void
    {
        $this->configure([LeadSettings::ATTACHMENT_MAX_MB => '1', LeadSettings::ATTACHMENT_TYPES => 'pdf'] + self::MAIL);
        $this->record('79990000011', 'admin@site.test')->setRole(Role::Admin);
        $this->em->flush();
        $count = fn (): array => [self::service(LeadRepository::class)->count([]), self::service(NoticeRepository::class)->count(['event' => LeadsEvent::NewLead->key()])];

        foreach (['brief', 'brief'] as $content) {
            self::assertTaken($this->take([Intake::PHONE => '79990000002'], [$this->scratchFile('brief.pdf', $content)]));
        }
        self::assertSame([1, 1], $count(), 'the repeat gives neither a lead nor a notice');

        $this->take([Intake::PHONE => '79990000002'], [$this->scratchFile('brief.pdf', 'another brief')]);
        self::assertSame([2, 2], $count(), 'another file is another lead');
    }

    #[Group('ACMS-LEAD-0010')]
    #[Group('ACMS-UI-0140')]
    #[Group('ACMS-US-0040')]
    public function testLeadsOfAddressBeyondLimitAreRefused(): void
    {
        for ($lead = 0; $lead < PublicForm::LIMIT; ++$lead) {
            self::assertTaken($this->take([Intake::PHONE => '7999000010'.$lead]));
        }

        $window = $this->take([Intake::PHONE => '79990000002']);

        self::assertSame(self::phrase('core.form.often'), trim($window->filter('.flash-error')->text()));
        self::assertSame(PublicForm::LIMIT, self::service(LeadRepository::class)->count([]));
    }

    #[Group('ACMS-LEAD-0010')]
    #[Group('ACMS-UI-0140')]
    #[Group('ACMS-CORE-1140')]
    #[Group('ACMS-CORE-1202')]
    #[Group('ACMS-US-0040')]
    public function testEnabledCaptchaTakesOnlyLeadWithPassedCheck(): void
    {
        $this->configure(WardCaptcha::enabled());

        $window = $this->fragment(self::WINDOW, self::PAGE);
        self::assertSame(WardCaptcha::SITE, $window->filter('form [data-captcha]')->attr('data-sitekey'));
        self::assertCount(1, $window->filter('form script[src*="bundles/core/captcha"]'), 'the widget brings its drawing script');

        $refused = $this->take([Intake::PHONE => '79990000002']);
        self::assertSame(self::phrase('core.form.captcha'), trim($refused->filter('.flash-error')->text()));

        self::service(HttpAnswers::class)->respond(new JsonMockResponse(['success' => true]));
        self::assertTaken($this->take([Intake::PHONE => '79990000002', WardCaptcha::FIELD => 'answer']));
        self::assertSame(1, self::service(LeadRepository::class)->count([]));
    }

    #[Group('ACMS-LEAD-0020')]
    #[Group('ACMS-US-0040')]
    public function testVisitorAttachesFilesOnlyUnderLimitOfSettings(): void
    {
        self::assertCount(0, $this->fragment(self::WINDOW, self::PAGE)->filter('input[type="file"]'), 'no limit, no field of files');

        $this->take([Intake::PHONE => '79990000002'], [$this->scratchFile('ignored.pdf', 'pdf')]);
        self::assertCount(0, self::service(LeadRepository::class)->findOneBy([])?->getAttachments() ?? self::fail('the lead is not filed'));

        $this->configure([LeadSettings::ATTACHMENT_MAX_MB => '1', LeadSettings::ATTACHMENT_TYPES => 'pdf']);
        $window = $this->fragment(self::WINDOW, self::PAGE);
        self::assertSame('.pdf', $window->filter('input[type="file"]')->attr('accept'));
        self::assertSame('multipart/form-data', $window->filter('form[hx-post]')->attr('hx-encoding'));
        self::assertNull($window->filter('.file-field')->attr('data-upload'), 'a visitor sends files with the form, the upload of the core takes signed-in users');

        $this->take([Intake::PHONE => '79990000003'], [$this->scratchFile('brief.pdf', 'pdf')]);
        $lead = self::service(LeadRepository::class)->findOneBy(['phone' => '79990000003']) ?? self::fail('the lead with a file is not filed');
        self::assertSame(['brief.pdf'], $lead->getAttachments()->map(static fn (LeadAttachment $attachment): string => $attachment->getFile()->getName())->toArray());

        $refused = $this->take([Intake::PHONE => '79990000004'], [$this->scratchFile('virus.exe', 'exe')]);
        self::assertSame(self::phrase('core.attachment.type', ['extension' => 'exe']), trim($refused->filter('.flash-error')->text()));
        self::assertNull(self::service(LeadRepository::class)->findOneBy(['phone' => '79990000004']));
    }

    /**
     * @param array<string, string> $fields
     * @param list<UploadedFile>    $files
     */
    private function take(array $fields, array $files = []): Crawler
    {
        return $this->client->request(
            'POST',
            self::WINDOW,
            $fields + [CsrfGuard::FIELD => $this->formToken(CsrfGuard::TOKEN_ID), Back::FIELD => self::PAGE],
            ['files' => $files],
            server: ['HTTP_HX-Request' => 'true'],
        );
    }

    private static function assertTaken(Crawler $window): void
    {
        self::assertStringContainsString(self::phrase('leads.window.taken'), $window->filter('[data-taken]')->text());
        self::assertCount(0, $window->filter('form[hx-post]'), 'the acceptance takes the place of the form');
    }

    private static function refusal(Crawler $window, string $field): string
    {
        $label = $window->filter('label')->reduce(static fn (Crawler $label): bool => $label->filter('[name="'.$field.'"]')->count() > 0);

        return trim($label->filter('.field-refusal')->text());
    }
}
