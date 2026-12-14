<?php

namespace App\Accounting\Exceptions;

use DomainException;

/** Base type so UI layers can catch every accounting rule failure at once. */
class AccountingException extends DomainException {}
