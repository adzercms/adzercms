<?php

return static function (string $root): void {
    if ('cli' === \PHP_SAPI && getenv('ADZERCMS_ENTRY') === $root) {
        return;
    }

    $locks = $root.'/var/lock';
    is_dir($locks) || @mkdir($locks, 0777, true);
    $request = 'cli' !== \PHP_SAPI;
    [$hold, $entry] = array_map(
        static fn (string $name) => fopen($locks.'/'.$name, 'ce') ?: throw new RuntimeException(sprintf('lock %s of the instance is not opened', $name)),
        $request ? ['serve', 'served'] : ['refresh', 'entry'],
    );

    if (!flock($hold, $request ? \LOCK_SH | \LOCK_NB : \LOCK_SH)) {
        $request || throw new RuntimeException('hold of the instance is not awaited');
        http_response_code(503);
        header('Retry-After: 30');
        exit();
    }
    if ($request && \function_exists('opcache_get_status')) {
        $cache = @opcache_get_status(false);
        $since = \is_array($cache) && $cache['opcache_enabled'] && isset($cache['opcache_statistics'])
            ? max($cache['opcache_statistics']['start_time'], $cache['opcache_statistics']['last_restart_time'])
            : null;
        $swapped = null === $since ? false : @filemtime($root.'/var/build/swapped');
        if (false !== $swapped && $swapped > $since) {
            foreach (opcache_get_status()['scripts'] ?? [] as ['full_path' => $script]) {
                !str_starts_with($script, $root.'/') || opcache_invalidate($script, true);
            }
            opcache_reset();
        }
        $GLOBALS['adzercms.swept'] = null !== $since && '' === (string) ini_get('opcache.file_cache');
    }
    flock($entry, \LOCK_SH);
    fclose($hold);

    $GLOBALS['adzercms.entry'] = $entry;
    $_SERVER['ADZERCMS_ENTRY'] = $root;
    putenv('ADZERCMS_ENTRY='.$root);
};
