<?php

namespace App\Modules\Payment\Services\Gateways;

use RuntimeException;

/** গেটওয়ের সাথে কথা বলা যায়নি বা গেটওয়ে না বলেছে — বার্তায় কোনো গোপন তথ্য থাকে না */
class GatewayException extends RuntimeException {}
