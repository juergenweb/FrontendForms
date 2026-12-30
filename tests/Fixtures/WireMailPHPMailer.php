<?php

declare(strict_types=1);

namespace FrontendForms\Tests\Fixtures;

use ProcessWire\WireMail;

/**
 * Stand-in for the WireMailPHPMailer module (only its class name and the Body property matter):
 * WireMailPHPMailer stores the HTML version in "Body" instead of "bodyHTML"
 */
class WireMailPHPMailer extends WireMail
{
}
