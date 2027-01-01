<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Text;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\AbstractWebResource;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkProcessor;
use League\CommonMark\Node\Block\Document as Tree;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;

final readonly class Document
{
    private const string EXTENSION = '.md';
    private const array CONFIG = [
        'html_input' => 'escape',
        'allow_unsafe_links' => false,
        'heading_permalink' => ['insert' => HeadingPermalinkProcessor::INSERT_NONE, 'apply_id_to_heading' => true, 'id_prefix' => ''],
        'external_link' => ['open_in_new_window' => true, 'noopener' => 'external', 'noreferrer' => 'external'],
    ];

    private function __construct(public string $title, public string $html)
    {
    }

    /** @param \Closure(string): ?string|null $address */
    public static function read(string $page, string $language, ?\Closure $address = null): ?self
    {
        $file = array_find([$page.'.'.$language.self::EXTENSION, $page.self::EXTENSION], static fn (string $file): bool => is_file($file));
        if (null === $file) {
            return null;
        }

        $environment = new Environment(self::CONFIG);
        foreach ([new CommonMarkCoreExtension(), new GithubFlavoredMarkdownExtension(), new HeadingPermalinkExtension(), new ExternalLinkExtension()] as $extension) {
            $environment->addExtension($extension);
        }
        $environment->addEventListener(DocumentParsedEvent::class, static fn (DocumentParsedEvent $parsed) => self::lead($parsed->getDocument(), $page, $address));
        $document = (new MarkdownParser($environment))->parse((string) file_get_contents($file));
        $title = $document->firstChild();
        if (!$title instanceof Heading || 1 !== $title->getLevel()) {
            throw new \LogicException(\sprintf('%s starts with its title', $file));
        }
        $title->detach();

        return new self(StringContainerHelper::getChildText($title), (new HtmlRenderer($environment))->renderDocument($document)->getContent());
    }

    /** @param \Closure(string): ?string|null $address */
    private static function lead(Tree $document, string $page, ?\Closure $address): void
    {
        $translation = \sprintf('~^%s(?:\.[a-z]{2})?%s$~', preg_quote(basename($page), '~'), preg_quote(self::EXTENSION, '~'));
        foreach (iterator_to_array($document->iterator(), false) as $link) {
            if (!$link instanceof AbstractWebResource) {
                continue;
            }
            $paragraph = $link->parent();
            if ($paragraph instanceof Paragraph && 1 === preg_match($translation, $link->getUrl())) {
                $paragraph->detach();
                continue;
            }
            $led = null === $address ? $link->getUrl() : $address($link->getUrl());
            if (null !== $led) {
                if ($link instanceof Image) {
                    $file = \dirname($page).'/'.$link->getUrl();
                    $size = is_file($file) ? getimagesize($file) : false;
                    $link->data->set('attributes', ['class' => 'screenshot'] + (false === $size ? [] : ['width' => (string) $size[0], 'height' => (string) $size[1]]));
                }
                $link->setUrl($led);
                continue;
            }
            foreach (iterator_to_array($link->children(), false) as $child) {
                $link->insertBefore($child);
            }
            $link->detach();
        }
    }
}
