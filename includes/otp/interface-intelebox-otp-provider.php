<?php
/**
 * Contract every OTP provider implements.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Interface Intelebox_OTP_Provider
 *
 * Adding a second provider means one class implementing this interface and
 * one entry in `Intelebox_OTP::providers()`.
 */
interface Intelebox_OTP_Provider
{

    /**
     * Stable provider id, stored in the `provider` setting.
     *
     * @return string
     */
    public function id(): string;

    /**
     * Human-readable provider name, shown in the admin select.
     *
     * @return string
     */
    public function label(): string;

    /**
     * Where a site owner gets an API key.
     *
     * @return string
     */
    public function signup_url(): string;

    /**
     * Check the shape of an API key.
     *
     * @param string $key Raw key as typed by the site owner.
     * @return string '' when the format is fine, a translated error otherwise.
     */
    public function validate_key( string $key ): string;

    /**
     * Ask the provider to send a code.
     *
     * @param string $e164      Number in E.164 form.
     * @param string $client_ip Visitor IP address, for the provider's rate limits.
     * @param string $locale    Two-letter site language.
     * @return Intelebox_OTP_Result
     */
    public function send( string $e164, string $client_ip, string $locale ): Intelebox_OTP_Result;

    /**
     * Check a code against a pending request.
     *
     * @param string $otp_id Provider request id.
     * @param string $code   Code the visitor typed.
     * @return Intelebox_OTP_Result
     */
    public function verify( string $otp_id, string $code ): Intelebox_OTP_Result;

    /**
     * Send the same request again.
     *
     * @param string $otp_id  Provider request id.
     * @param string $channel Optional channel, e.g. `sms`.
     * @return Intelebox_OTP_Result
     */
    public function resend( string $otp_id, string $channel = '' ): Intelebox_OTP_Result;
}
