<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\PublicApi;

enum MemberKind
{
    case Method;
    case Property;
    case Constant;
    case EnumCase;
}
