<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Module;

use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Tests\RecordTables;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class RecordTablesTest extends TestCase
{
    #[Group('ACMS-TEST-0207')]
    #[Group('ACMS-UI-0264')]
    public function testTableOfRecordsOutsideTheListingIsRefused(): void
    {
        $files = new Filesystem();
        $package = $files->tempnam(sys_get_temp_dir(), 'adzercms-tables-');
        $files->remove($package);
        foreach ([
            'records' => "<div>\n<table>\n<tr><td>{{ row }}</td></tr>\n</table>\n<table style=\"--rows: 2\"><tr><td></td></tr></table></div>",
            'document' => '<table class="doc-items"><tr><td>{{ item }}</td></tr></table>',
            'comparison' => '<table><tr><th scope="row">{{ label }}</th><td>{{ value }}</td></tr></table>',
            'order' => '<table><tr><td>{{ item }}</td></tr><tfoot><tr><td>{{ total }}</td></tr></tfoot></table>',
            'cart' => "<table><tr><td>{{ item }}</td></tr>{% include '@Shop/_totals.html.twig' %}</table>",
        ] as $name => $markup) {
            $files->dumpFile($package.'/templates/admin/'.$name.'.html.twig', $markup);
        }

        try {
            $found = RecordTables::found($package);
        } finally {
            $files->remove($package);
        }

        $told = ': records go through the listing of the theme, values of one record go in rows';
        self::assertSame([$package.'/templates/admin/records.html.twig:2'.$told, $package.'/templates/admin/records.html.twig:5'.$told], $found);
        self::assertSame([], RecordTables::found(Registry::path('adzercms/theme')), 'the listing itself');
        self::assertSame([], RecordTables::found(Registry::path('adzercms/contracts')), 'a package without templates');
    }
}
