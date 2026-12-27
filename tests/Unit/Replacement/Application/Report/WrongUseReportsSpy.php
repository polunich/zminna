<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\Report;

use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Tests\Unit\Shared\Application\Report\WrongUseReportsSpy as SharedWrongUseReportsSpy;

/**
 * @extends SharedWrongUseReportsSpy<WrongUse>
 */
final class WrongUseReportsSpy extends SharedWrongUseReportsSpy implements WrongUseReports {}
