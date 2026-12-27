<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain;

use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * a filter through which a text passes to be shown, such as `the_content`,
 * with the tags of the text replaced:
 * each call of the filter sets the tags aside at the priority
 * and puts their values back at its end,
 * for the kind of the text that the filter returns
 *
 * @api
 */
final readonly class DisplayFilter
{
    /**
     * @api
     *
     * @param string $hookName the name of the filter
     * @param int $priority the priority at which the tags are set aside,
     *        before the callbacks that render the text, such as `esc_html()`
     * @param TextKind $textKind the kind of the text that the filter returns
     *
     * @throws \InvalidArgumentException when the name of the filter is empty
     *         or names a hook of the public API, such as `zminna_value_text`,
     *         whose values are never read as tags,
     *         or the kind keeps the tags as written,
     *         which leaves nothing to replace
     */
    public function __construct(
        private string $hookName,
        private int $priority,
        private TextKind $textKind,
    ) {
        if ($hookName === '') {
            throw new \InvalidArgumentException(
                'the name of a display filter is empty.',
            );
        }

        if (PublicApiHooks::contain($hookName)) {
            throw new \InvalidArgumentException(sprintf(
                'the hook %s cannot be a display filter: the values that it passes are never read as tags.',
                json_encode($hookName, MessageValue::FLAGS),
            ));
        }

        if ($textKind === TextKind::Verbatim) {
            throw new \InvalidArgumentException(sprintf(
                'the display filter %s has the text kind verbatim, which replaces no tag; a display filter has the text kind HTML or plain text.',
                json_encode($hookName, MessageValue::FLAGS),
            ));
        }
    }

    public function hookName(): string
    {
        return $this->hookName;
    }

    public function priority(): int
    {
        return $this->priority;
    }

    public function textKind(): TextKind
    {
        return $this->textKind;
    }
}
