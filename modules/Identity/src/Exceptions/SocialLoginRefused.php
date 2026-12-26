<?php

namespace Modules\Identity\Exceptions;

use RuntimeException;

/**
 * A social login that must not open an account. The message is shown to the user.
 */
class SocialLoginRefused extends RuntimeException {}
