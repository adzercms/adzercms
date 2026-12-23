<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Upload;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Attribute\AsTwigFunction;

final readonly class FormUploads
{
    public function __construct(private Uploads $uploads, private RequestStack $requests)
    {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
    public function place(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->isMethod('POST') || !$request->request->has(Uploads::FIELD) || !$request->hasSession()) {
            return;
        }

        $taken = [];
        foreach (array_filter($request->request->all(Uploads::FIELD), is_string(...)) as $key) {
            $upload = $this->uploads->take($key, $request->getSession()->getId());
            if (null !== $upload) {
                $taken[$key] = $upload;
            }
        }
        $request->request->remove(Uploads::FIELD);
        $request->attributes->set(Uploads::FIELD, $taken);

        parse_str(implode('&', array_map(static fn (string $key, array $upload): string => rawurlencode($upload[0]).'='.$key, array_keys($taken), $taken)), $files);
        array_walk_recursive($files, static function (mixed &$leaf) use ($taken): void {
            $leaf = \is_string($leaf) ? $taken[$leaf][1] : $leaf;
        });
        foreach ($files as $name => $value) {
            $sent = $request->files->get((string) $name);
            $request->files->set((string) $name, \is_array($sent) && \is_array($value) ? array_replace_recursive($sent, $value) : $value);
        }
    }

    /** @return array<string, string> */
    #[AsTwigFunction('returned_uploads')]
    public function returned(string $field): array
    {
        $names = [];
        foreach ($this->requests->getMainRequest()?->attributes->all(Uploads::FIELD) ?? [] as $key => [$name, $file]) {
            if ($name === $field && $this->uploads->restore($file, $field)) {
                $names[$key] = $file->getClientOriginalName();
            }
        }

        return $names;
    }
}
