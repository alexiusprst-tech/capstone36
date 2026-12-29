<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when the mail payload/DATA has already been transmitted (or connection dropped mid-response),
 * so the mailer may have accepted the message even though no confirmation response was received.
 */
class ConfirmationDeliveryUncertainException extends RuntimeException {}
