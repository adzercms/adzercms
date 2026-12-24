<?php

declare(strict_types=1);

namespace AdzerCMS\Posts;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\Post;
use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Posts\Entity\Publication;
use AdzerCMS\Posts\Repository\PublicationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Clock\now;

final readonly class Publications
{
    public const MARK = 'posts';
    public const ATTEMPTS = 5;

    /** @param iterable<PostSource> $sources */
    public function __construct(
        private PublicationRepository $publications,
        private Switches $switches,
        private EntityManagerInterface $em,
        #[AutowireIterator(PostSource::class)]
        private iterable $sources,
        private TranslatorInterface $translator,
    ) {
    }

    /** @return array<string, TranslatableInterface> */
    public function channels(): array
    {
        return array_map(static fn (array $channel): TranslatableInterface => $channel[0]->name(), $this->switches->enabled(PostChannel::class));
    }

    /** @return array<string, TranslatableInterface> */
    public function unpublished(PostSource $source, string $record): array
    {
        $channels = $this->channels();

        return [] === $channels ? [] : array_diff_key($channels, array_flip($this->publications->channels($source->key(), $record)));
    }

    public function submit(PostSource $source, string $record): void
    {
        $post = $source->post($record);
        if (null === $post) {
            return;
        }

        foreach (array_keys($this->unpublished($source, $record)) as $channel) {
            $this->em->persist(new Publication($source->key(), $record, $channel, $post->title));
        }
        $this->em->flush();
    }

    /** @return \Generator<int, PublicationState> */
    public function send(): \Generator
    {
        $this->publications->abandon();
        $channels = $this->switches->enabled(PostChannel::class);
        foreach ($this->publications->due(array_keys($channels), now()) as $id) {
            $publication = $this->publications->claim($id);
            if (null === $publication) {
                continue;
            }

            $post = $this->post($publication);
            if (null === $post) {
                $this->em->remove($publication);
                $this->em->flush();

                continue;
            }

            $this->deliver($publication, $post, ...$channels[$publication->getChannel()]);
            $this->em->flush();
            yield $id => $publication->getState();
        }
    }

    public function repeat(Publication $publication): bool
    {
        if (!$publication->isRefused()) {
            return false;
        }
        $publication->repeat();
        $this->em->flush();

        return true;
    }

    public function drop(Publication $publication): bool
    {
        if (!$publication->isRemovable()) {
            return false;
        }
        $this->em->remove($publication);
        $this->em->flush();

        return true;
    }

    private function post(Publication $publication): ?Post
    {
        foreach ($this->sources as $source) {
            if ($publication->getSource() === $source->key()) {
                return $source->post($publication->getRecord());
            }
        }

        return null;
    }

    private function deliver(Publication $publication, Post $post, PostChannel $channel, Credentials $credentials): void
    {
        $filesystem = new Filesystem();
        $photos = [];
        try {
            foreach ($post->photos as $photo) {
                $photos[] = $path = $filesystem->tempnam(sys_get_temp_dir(), 'post', '.jpg');
                $filesystem->dumpFile($path, Photos::jpeg($photo));
            }
            $publication->publish($channel->publish($credentials, $post->illustrated($photos), $publication->key()));
        } catch (PostFailed $failure) {
            $reason = $failure->reason->trans($this->translator);
            if ($failure->again && $publication->getAttempts() + 1 < self::ATTEMPTS) {
                $publication->postpone($reason, now()->modify(\sprintf('+%d minutes', 2 ** $publication->getAttempts())));
            } else {
                $publication->refuse($reason);
            }
        } finally {
            $filesystem->remove($photos);
        }
    }
}
