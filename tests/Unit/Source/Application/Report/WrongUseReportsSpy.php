<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Report;

use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Report\WrongUseReports;
use Polunich\Zminna\Tests\Unit\Shared\Application\Report\WrongUseReportsSpy as SharedWrongUseReportsSpy;

/**
 * @extends SharedWrongUseReportsSpy<WrongUse>
 */
final class WrongUseReportsSpy extends SharedWrongUseReportsSpy implements WrongUseReports {}
