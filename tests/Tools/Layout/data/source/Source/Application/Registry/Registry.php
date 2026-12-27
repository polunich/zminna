<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Source\Application\Registry;

use Polunich\Zminna\Tests\Tools\Layout\Data\Source\Application\Report\Report;
use Polunich\Zminna\Tests\Tools\Layout\Data\Source\Application\Report\Reports;

final class Registry
{
    public function __construct(public Reports $reports, public Report $last) {}
}
