<?php

declare(strict_types=1);

/*
 * with a cold cache of PHPStan, the tests of the rules need more memory
 * than the default limit of PHP, 128M
 */
ini_set('memory_limit', '512M');
