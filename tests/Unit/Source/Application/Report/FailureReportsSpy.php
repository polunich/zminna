<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Report;

use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Tests\Unit\Shared\Application\Report\FailureReportsSpy as SharedFailureReportsSpy;

/**
 * @extends SharedFailureReportsSpy<Failure>
 */
final class FailureReportsSpy extends SharedFailureReportsSpy implements FailureReports {}
