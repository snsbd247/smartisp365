<?php

namespace App\Modules\Network\Services\RouterOs;

/** রাউটারে ঢোকা যাচ্ছে না বা মাঝপথে লাইন কেটেছে — পরে আবার চেষ্টা করা যায় */
class RouterUnreachable extends RouterException {}
