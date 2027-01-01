<?php

namespace App\Modules\Olt\Services\Cli;

use RuntimeException;

/** OLT এর কমান্ড লাইনে ঢোকা যায়নি, বা OLT কমান্ড নেয়নি */
class CliException extends RuntimeException {}
