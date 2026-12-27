<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Report;

use Polunich\Zminna\Shared\Application\Report\FailureReports as SharedFailureReports;

/**
 * the reports of the failures that the replacement of tags meets
 *
 * @internal
 *
 * @extends SharedFailureReports<Failure>
 */
interface FailureReports extends SharedFailureReports {}
