<?php

namespace App\Services\Ai;

use RuntimeException;

/** The company's monthly AI budget is used up and it asked to be stopped there. The message is for a person. */
class AiBudgetExceeded extends RuntimeException {}
