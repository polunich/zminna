<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\Report;

use Polunich\Zminna\Replacement\Application\Report\Failure;
use Polunich\Zminna\Replacement\Application\Report\FailureReports;
use Polunich\Zminna\Tests\Unit\Shared\Application\Report\FailureReportsSpy as SharedFailureReportsSpy;

/**
 * @extends SharedFailureReportsSpy<Failure>
 */
final class FailureReportsSpy extends SharedFailureReportsSpy implements
    FailureReports {}
