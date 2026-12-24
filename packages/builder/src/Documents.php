<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class Documents implements ValueResolverInterface
{
    public const SOURCE = '_document';

    public function __construct(
        #[AutowireLocator(DocumentSource::class)]
        private ContainerInterface $sources,
    ) {
    }

    /** @return iterable<Document> */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if (Document::class !== $argument->getType()) {
            return [];
        }
        $source = $this->sources->get($request->attributes->getString(self::SOURCE));

        return [($source instanceof DocumentSource ? $source->document($request) : null) ?? throw new NotFoundHttpException()];
    }
}
