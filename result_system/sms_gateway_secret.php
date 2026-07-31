<?php
// File: result_system/sms_gateway_secret.php
// IMPORTANT: এই file backup রাখুন। এটি হারালে saved API key decrypt হবে না.

if (!defined('AUTOMAS_SMS_SECRET_HEX')) {
    define(
        'AUTOMAS_SMS_SECRET_HEX',
        '24735a1aaac0ae31aeff0c7bd7f0408ab76f76c56ee7f66e8176ca9cb2403b2a'
    );
}
