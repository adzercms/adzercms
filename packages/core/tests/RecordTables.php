<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests;

use Symfony\Component\Finder\Finder;

// ACMS-TEST-0207
final class RecordTables
{
    private const TABLE = '~<table(?![^>]*\sclass=)[^>]*>.*?(?:</table>|\z)~s';
    private const OTHER = '~\btable\.columns\b|\bscope="row"|<tfoot\b|_totals\.html\.twig~';

    /** @return list<string> */
    public static function found(string $directory): array
    {
        $templates = $directory.'/templates';
        if (!is_dir($templates)) {
            return [];
        }

        $found = [];
        foreach (Finder::create()->files()->in($templates)->name('*.twig')->sortByName() as $file) {
            $text = $file->getContents();
            preg_match_all(self::TABLE, $text, $tables, \PREG_OFFSET_CAPTURE);
            foreach ($tables[0] as [$table, $offset]) {
                if (1 !== preg_match(self::OTHER, $table)) {
                    $found[] = \sprintf('%s:%d: records go through the listing of the theme, values of one record go in rows', $file->getPathname(), 1 + substr_count($text, "\n", 0, $offset));
                }
            }
        }

        return $found;
    }
}
