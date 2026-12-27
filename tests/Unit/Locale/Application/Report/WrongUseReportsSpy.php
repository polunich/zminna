<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\Report;

use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Application\Report\WrongUseReports;
use Polunich\Zminna\Tests\Unit\Shared\Application\Report\WrongUseReportsSpy as SharedWrongUseReportsSpy;

/**
 * @extends SharedWrongUseReportsSpy<WrongUse>
 */
final class WrongUseReportsSpy extends SharedWrongUseReportsSpy implements WrongUseReports {}
