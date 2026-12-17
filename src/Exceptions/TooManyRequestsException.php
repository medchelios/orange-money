<?php

namespace Tmoh\OrangeMoney\Exceptions;

/** Orange throttled the request; no money moved, retry later. */
class TooManyRequestsException extends OrangeMoneyException {}
