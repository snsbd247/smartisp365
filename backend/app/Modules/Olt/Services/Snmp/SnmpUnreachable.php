<?php

namespace App\Modules\Olt\Services\Snmp;

/** কোনো উত্তর নেই। ভুল community তেও ডিভাইস চুপ থাকে, তাই দুটো আলাদা করা যায় না। */
class SnmpUnreachable extends SnmpException {}
