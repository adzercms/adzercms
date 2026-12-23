<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Upload;

use AdzerCMS\Core\Upload\FormUploads;
use AdzerCMS\Core\Upload\Uploads;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class FormUploadsTest extends TestCase
{
    private string $directory;
    private Uploads $uploads;
    private Session $session;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/form-uploads-'.bin2hex(random_bytes(4));
        $this->uploads = new Uploads($this->directory);
        $this->session = new Session(new MockArraySessionStorage());
        $this->session->start();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove([$this->directory, $this->directory.'-source']);
    }

    #[Group('ACMS-UI-0124')]
    public function testFileComesUnderTheNumberOfItsField(): void
    {
        [$request] = $this->send([
            $this->upload('fourth.txt', 'parts[4]'),
            $this->upload('first.txt', 'parts[1]'),
            $this->upload('front.txt', 'pages[]'),
            $this->upload('back.txt', 'pages[]'),
            $this->upload('cover.txt', 'cover'),
        ]);

        $files = $request->files->all();
        array_walk_recursive($files, static function (mixed &$file): void {
            $file = $file instanceof UploadedFile ? $file->getClientOriginalName() : $file;
        });
        self::assertSame(['parts' => [4 => 'fourth.txt', 1 => 'first.txt'], 'pages' => ['front.txt', 'back.txt'], 'cover' => 'cover.txt'], $files);
    }

    #[Group('ACMS-UI-0212')]
    public function testFileLeftByARefusedFormGoesBackToItsField(): void
    {
        [$left, $moved] = [$this->upload('left.txt', 'parts[1]'), $this->upload('moved.txt', 'parts[2]')];
        [$request, $form] = $this->send([$left, $moved]);
        $files = $request->files->all('parts');
        self::assertInstanceOf(UploadedFile::class, $files[2]);
        $files[2]->move($this->directory.'/stored', 'moved.txt');

        self::assertSame([$left => 'left.txt'], $form->returned('parts[1]'));
        self::assertSame([], $form->returned('parts[2]'));
        $again = $this->uploads->take($left, $this->session->getId());
        self::assertNotNull($again);
        self::assertSame(['parts[1]', 'left.txt'], [$again[0], $again[1]->getClientOriginalName()]);
    }

    /**
     * @param list<string> $keys
     *
     * @return array{Request, FormUploads}
     */
    private function send(array $keys): array
    {
        $request = Request::create('/form', 'POST', [Uploads::FIELD => $keys]);
        $request->setSession($this->session);
        $requests = new RequestStack();
        $requests->push($request);
        $form = new FormUploads($this->uploads, $requests);
        $form->place(new RequestEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST));

        return [$request, $form];
    }

    private function upload(string $name, string $field): string
    {
        $path = $this->directory.'-source/'.$name;
        (new Filesystem())->dumpFile($path, $name);

        return $this->uploads->keep(new UploadedFile($path, $name, 'text/plain', null, true), $field, $this->session->getId()) ?? self::fail('the upload is not kept');
    }
}
