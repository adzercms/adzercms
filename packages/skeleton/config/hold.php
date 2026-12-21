<?php

(static function (string $root): void {
    ((@include $root.'/vendor/adzercms/core/config/hold.php') ?: require $root.'/var/build/hold.php')($root);
})(dirname(__DIR__));
