<?php

namespace App\Support;

use RuntimeException;

/**
 * The payment gateway could not be asked about a payment (unreachable, timed out, refused our credentials). Nothing
 * is known about the payment then: it is neither paid nor unpaid. Kept apart from "the money is confirmed but the
 * order could not be saved" so staff are not told a payment is confirmed when it has not even been checked.
 */
class PaymentGatewayCheckFailed extends RuntimeException {}
