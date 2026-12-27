<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\Report;

use Polunich\Zminna\Shared\Application\Report\FailureReports as SharedFailureReports;

/**
 * the reports of the failures of what the locale of a page relies on
 *
 * @internal
 *
 * @extends SharedFailureReports<Failure>
 */
interface FailureReports extends SharedFailureReports {}
