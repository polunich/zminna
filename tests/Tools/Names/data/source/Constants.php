<?php

declare(strict_types=1);

namespace {
    const NAMES_ITEM = 1;
    const NAMES_SHARED = 1;
    const NAMES_TWIN = 1;
    const names_lower = 1;

    final class NAMES_SHARED {}

    /** @param names_lower $lower */
    function names_take_lower(object $lower): void {}
}

namespace Polunich\Zminna\Tests\Tools\Names\Data {
    use Polunich\Zminna\Tests\Tools\Names\Data\Named;

    use const Polunich\Zminna\Tests\Tools\Names\Data\Named\LIMIT;

    const NAMES_TWIN = 2;

    final class Constants
    {
        /** @param PHP_INT_SIZE $value */
        public function global(int $value): void {}

        /** @param NAMES_TWIN $value */
        public function twin(int $value): void {}

        /** @param Named\LIMIT $value */
        public function qualified(int $value): void {}

        /** @param LIMIT $value */
        public function imported(int $value): void {}

        /** @param int<0, PHP_INT_SIZE> $value */
        public function bound(int $value): void {}

        /** @param PHP_EOL<int> $value */
        public function base(mixed $value): void {}

        /** @param array{PHP_EOL: int} $value */
        public function arrayKey(array $value): void {}

        /** @param object{PHP_EOL: int} $value */
        public function objectKey(object $value): void {}

        /** @Acme\Note(PHP_EOL, key=E_ALL) */
        public function doctrine(): void {}

        /** @param callable<NAMES_ITEM>(NAMES_ITEM): NAMES_ITEM $value */
        public function callableTemplate(callable $value): void {}

        /**
         * @param callable<NAMES_ITEM>(NAMES_ITEM): void $value
         * @return NAMES_ITEM
         */
        public function afterTemplate(callable $value): void {}

        /** @return array{PHP_EOL, PHP_EOL} */
        public function twice(): void {}

        /** @param \NAMES_SHARED $value */
        public function shared(object $value): void {}

        /** @param NO_SUCH_NAME $value */
        public function unknown(object $value): void {}

        /** @param INT $value */
        public function keyword(int $value): void {}

        /** @return NULL */
        public function keywordConstant(): void {}
    }

    /**
     * @template NAMES_ITEM
     */
    final class Holder
    {
        /** @param NAMES_ITEM $value */
        public function hold(mixed $value): void {}
    }

    /**
     * @phpstan-type NAMES_ITEM 1
     */
    final class Aliased
    {
        /** @param NAMES_ITEM $value */
        public function take(int $value): void {}
    }

    /**
     * @phpstan-import-type Missing from NAMES_ITEM
     */
    final class Imported {}

    /**
     * @method NAMES_ITEM pick<NAMES_ITEM>(NAMES_ITEM $value)
     */
    final class MethodTemplate {}

    /**
     * @method void wait(int $a = PHP_INT_SIZE, int $b = Named\LIMIT)
     * @method void stop(int $c = NO_SUCH_CONSTANT)
     * @method void halt(int $d = \NO_SUCH_GLOBAL)
     */
    final class Defaults {}

    final class Digits
    {
        /** @param ENT_HTML5 $value */
        public function digit(int $value): void {}
    }
}
