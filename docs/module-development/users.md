# Users

English | [Русский](users.ru.md)

Instructions for the sign-up of visitors, the transfer of customers from another system and the limits of the administrator: how they create users and whether they can install modules. You need to know PHP and Symfony and have the `Hours` module from [Writing a module](../module-development.md).

## Let visitors sign up

On a new site only the administrator creates users. The administrator can let visitors sign up with "Users sign up themselves" in "Settings" → "General". If your module makes no sense without sign-up, it opens sign-up itself, and the setting disappears. To let customers open [an account with the opening hours](admin-and-account.md#add-a-page-to-the-customer-account-area) by themselves, create `modules/hours/src/HoursPolicy.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\AccountPolicy;
use AdzerCMS\Core\Entity\User;

final class HoursPolicy implements AccountPolicy
{
    public function registration(): bool
    {
        return true;
    }

    public function registered(User $user): void
    {
    }

    public function deletion(): bool
    {
        return true;
    }

    public function deletionRefusal(User $user): ?Refusal
    {
        return null;
    }

    public function removalRefusals(User ...$users): array
    {
        return [];
    }

    public function archived(User $user): void
    {
    }

    public function changed(User $user): void
    {
    }

    public function removing(User $user): ?Refusal
    {
        return null;
    }
}
```

The sign-in page now has the "Sign up" link. A visitor enters a phone number or an email, and the site sends a sign-in link there. So [mail](../installation.md#first-settings) or an SMS module must be set up, otherwise the visitor sees that sign-up is unavailable. If the site has [login services](sign-in.md), their buttons create accounts too.

The other methods let your module take part in the life of an account:

- `registered()` is called when a visitor has signed up, in any way. For example, you can create a loyalty card for the customer here. When the administrator creates a user, the method isn't called
- `deletion()` returns `true` if customers may delete their accounts. The "Record deletion" block appears in the profile, on the "Security" tab
- `deletionRefusal()` returns the reason why this customer can't delete the account now, for example an order that hasn't been delivered. The customer sees the reason. `null` allows the deletion
- `removalRefusals()` returns the reasons why the administrator can't delete these users: an array of `Refusal` with the user id as the key. The list of users asks about its whole page at once, so find the answer with one database query. Such a user has "Archive" in the menu instead of "Delete user"
- `archived()` is called when the administrator has moved the user to the archive, `changed()` after any change of the status
- `removing()` is called before the administrator deletes the user for good. Delete the records of your module about this user here and return `null`. If something can't be deleted now, for example another server doesn't answer, return the reason: the administrator sees it, the user stays, and the next try calls the method again. What other modules have already deleted doesn't come back, so give a class that can refuse the attribute `#[AsTaggedItem(priority: 10)]`: it's called before the others

If several modules have such a class, one `true` is enough to open sign-up, and one refusal is enough to forbid a deletion.

## Create users from code

Export the customers from the other program to a file with the phone, the email, the last name and the first name:

```text
+7 900 111-22-33,anna@company.example,Lebedeva,Anna
8 900 444-55-66,boris@company.example,Orlov,Boris
12345,wrong,,
+7 900 111-22-33,,Copy,Anna
```

Write a command that transfers them to the site, `modules/hours/src/Command/CustomersCommand.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Command;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Contacts;
use AdzerCMS\Core\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(name: 'hours:customers', description: 'Creates customers from a CSV file: phone, email, last name, first name')]
final class CustomersCommand
{
    public function __construct(
        private readonly Contacts $contacts,
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(OutputInterface $output, #[Argument('Path to the file')] string $file): int
    {
        foreach (file($file, \FILE_IGNORE_NEW_LINES) ?: [] as $line => $row) {
            [$phone, $email, $lastName, $firstName] = str_getcsv($row, escape: '') + ['', '', '', ''];
            $user = new User();
            $contacts = $this->contacts->free(['phone' => (string) $phone, 'email' => (string) $email], $user);
            if ($contacts instanceof Refusal) {
                $output->writeln(\sprintf('line %d: %s', $line + 1, $contacts->reason->trans($this->translator)));
                continue;
            }

            $user->setPhone($contacts['phone'])->setEmail($contacts['email'])->setName($lastName, $firstName, null);
            $this->em->persist($user);
            $this->em->flush();
        }

        return Command::SUCCESS;
    }
}
```

Run it. Anna and Boris become users, and the command explains what is wrong with the other two lines:

```sh
bin/console hours:customers customers.csv
```

```text
line 3: Phone is malformed
line 4: Phone is taken by user #2
```

- `Contacts::free()` checks the contacts and brings them to one form: both `+7 900 111-22-33` and `8 900 111-22-33` become `79001112233`. The site finds people by this form when they sign in. It returns a `Refusal` if a contact is wrong or belongs to another user. The site accepts only Russian phone numbers
- To change the contacts of an existing user, pass this user as the second argument. Their own phone number and email don't count as taken
- `Contacts::forms()` does the same without looking for other users. It suits a form that sends the contacts to another system
- The new user is a customer without a password. The customer sets a password with the "Forgot password?" link or signs in through [a service that has verified the same email](sign-in.md#how-the-site-finds-the-account)
- For an administrator add `setRole(Role::Admin)`, the enum is `AdzerCMS\Core\Account\Role`

If customers sign up in a form of your own module, call `AdzerCMS\Core\Account\Registration::open($phone, $email)` instead of `new User()`. It also records that the customer has accepted the terms and calls `registered()` of all modules. Don't use it for a transfer: these customers haven't accepted anything on your site.

## Create users on other sites

The example: a company has a separate site in every city, and the administrator works on the main one. When the administrator presses "+ User", the form should offer a choice of the city, and the user should appear on the site of that city. Create `modules/hours/src/Branches.php`. The addresses are made up for this example:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Account\Newcomer;
use AdzerCMS\Contracts\Account\UserPlaces;
use AdzerCMS\Contracts\Refusal;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class Branches implements UserPlaces
{
    private const SITES = ['kazan' => 'https://kazan.example', 'perm' => 'https://perm.example'];

    public function __construct(
        private HttpClientInterface $http,
        #[Autowire(env: 'BRANCH_TOKEN')]
        private string $token,
    ) {
    }

    public function label(): TranslatableInterface
    {
        return t('hours.branch.label');
    }

    public function places(): array
    {
        return ['kazan' => 'Kazan', 'perm' => 'Perm'];
    }

    public function create(string $place, Newcomer $newcomer): ?Refusal
    {
        try {
            $status = $this->http->request('POST', self::SITES[$place].'/api/customers', [
                'auth_bearer' => $this->token,
                'json' => $newcomer,
                'max_duration' => 15,
            ])->getStatusCode();
        } catch (TransportExceptionInterface) {
            return new Refusal(t('hours.branch.silent'));
        }

        return $status < 300 ? null : new Refusal(t('hours.branch.refused'));
    }
}
```

Add the texts: `hours.branch.label` is `Branch`, `hours.branch.silent` is `The site of the branch does not answer`, `hours.branch.refused` is `The site of the branch has not created the customer`. Add the empty line `BRANCH_TOKEN=` to `.env` and the same line with the token to `.env.local`: git doesn't get this file.

- `label()` is the name of the new field in the form, `places()` is the list for it. "This site" stands first in the list
- `create()` receives the key of the chosen place and a `Newcomer`: the name, the phone, the email and the password from the form. Your site has checked only the form of the contacts and the length of the password. Whether the contacts are free, the other site checks
- When `create()` returns a `Refusal`, the administrator sees the reason, and the form stays filled in. `null` means that the user has been created
- The user doesn't appear in the list of your site. The note, the role and the status aren't passed on
- Only one module of the site can add such a list

## Forbid creating users by hand

If all employees come [with the company account](sign-in.md#add-a-sign-in-button) and nobody should create users by hand, add a class to the `acme/keycloak` module, `modules/keycloak/src/EmployeesOnly.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Keycloak;

use AdzerCMS\Contracts\Account\UserCreation;

final class EmployeesOnly implements UserCreation
{
    public function here(): bool
    {
        return false;
    }
}
```

The "+ User" button disappears from the "Users" section. If the site has a list of [other sites](#create-users-on-other-sites), the button stays, but "This site" is no longer in the list. Your own code can still create users.

## Protect a form from spam

A signed-in customer can send a ticket or a question about a product 5 times in 10 minutes, a reply in a ticket or a review 30 times. After that the site answers "Too many submissions. Try again later". If customers write something in a form of your module too, get `AdzerCMS\Core\Ui\PublicForm` in the constructor and call it before you save the text:

```php
$refusal = $this->form->written('pigeon', $user);
```

`null` means that the text can be saved. Otherwise show the `reason` of the refusal and leave what the customer has typed in the form. The first argument is any name of the form: every form has a count of its own.

Customers send messages of a chat many times in a row. For such a form call `series()` instead of `written()`: it allows 30 times. Neither method limits an administrator. For a form that visitors send without signing in, there is [a check with a captcha](services.md#add-a-captcha).

## Choose a role for a new user

The form of a user has the "Role" field with the values "User" and "Administrator" only when there is something for a customer to do on the site: at least one module adds [a page to the account area](admin-and-account.md#add-a-page-to-the-customer-account-area). Without such modules the field isn't there, and every user the administrator creates is an administrator too.

## Forbid installing modules

The example: a studio looks after the site of a client. The client works in the admin panel, but only the studio installs and removes modules. Create `modules/hours/src/StudioOnly.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Module\ModuleManagement;
use AdzerCMS\Core\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class StudioOnly implements ModuleManagement
{
    public function __construct(private Security $security)
    {
    }

    public function allowed(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof User && 'support@studio.example' === $user->getEmail();
    }
}
```

The site asks `allowed()` on every page. For everyone except your user the "Extensions" section and its settings page disappear, and their addresses lead to the home page of the account area. The console still installs modules as before.
