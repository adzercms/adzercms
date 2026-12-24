<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use Symfony\Component\Routing\Generator\CompiledUrlGenerator;

final class SiteUrls extends CompiledUrlGenerator
{
    private const HOME = [['text', Home::PATH]];

    /**
     * @param array<mixed> $variables
     * @param array<mixed> $defaults
     * @param array<mixed> $requirements
     * @param array<mixed> $tokens
     * @param array<mixed> $parameters
     * @param array<mixed> $hostTokens
     * @param array<mixed> $requiredSchemes
     */
    protected function doGenerate(array $variables, array $defaults, array $requirements, array $tokens, array $parameters, string $name, int $referenceType, array $hostTokens, array $requiredSchemes = []): string
    {
        $hosts = $this->context->getParameter(Hosts::PARAMETER);
        $role = $defaults[Hosts::ROLE] ?? null;
        if (Hosts::SITE === $role && [] === $variables && $this->home($name)) {
            $tokens = self::HOME;
        }
        $target = $hosts instanceof Hosts ? $hosts->target(\is_string($role) ? $role : null, $this->context) : null;
        if (null === $target) {
            if (self::ABSOLUTE_PATH === $referenceType && Hosts::SHARED !== $role && Hosts::away($this->context)) {
                $referenceType = self::ABSOLUTE_URL;
            }

            return parent::doGenerate($variables, $defaults, $requirements, $tokens, $parameters, $name, $referenceType, $hostTokens, $requiredSchemes);
        }

        $own = $this->context;
        $this->context = $target;
        try {
            return parent::doGenerate($variables, $defaults, $requirements, $tokens, $parameters, $name, self::ABSOLUTE_URL, $hostTokens, $requiredSchemes);
        } finally {
            $this->context = $own;
        }
    }

    private function home(string $name): bool
    {
        $home = $this->context->getParameter(Home::PARAMETER);

        return $home instanceof Home && $home->route() === $name;
    }
}
