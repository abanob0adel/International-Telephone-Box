<?php
/**
 * Result of one OTP provider call.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Intelebox_OTP_Result
 *
 * A plain value object so the REST layer, the integrations and the admin log
 * never have to know a provider's response shape.
 */
class Intelebox_OTP_Result
{

    /**
     * Whether the call succeeded.
     *
     * @var bool
     */
    public $ok = false;

    /**
     * Provider request id. Never sent to visitors.
     *
     * @var string
     */
    public $otp_id = '';

    /**
     * Channel the provider used: `sms`, `whatsapp`, `email` or `telegram`.
     *
     * @var string
     */
    public $channel = '';

    /**
     * Recipient as the provider masked it, e.g. `+20****78`.
     *
     * @var string
     */
    public $masked = '';

    /**
     * Whether a code matched on verify.
     *
     * @var bool
     */
    public $matched = false;

    /**
     * Provider status: `pending`, `approved`, `failed` or `expired`.
     *
     * @var string
     */
    public $status = '';

    /**
     * One of the plugin's error codes; '' on success.
     *
     * `bad_key`, `no_balance`, `blocked`, `no_channel`, `invalid_number`,
     * `rate_limited`, `wrong_code`, `expired`, `too_many_attempts`, `unavailable`.
     *
     * @var string
     */
    public $error = '';

    /**
     * Seconds to wait before retrying, from the provider's `Retry-After`.
     *
     * @var int
     */
    public $retry_after = 0;

    /**
     * Provider's own error type, kept for the admin log only.
     *
     * @var string
     */
    public $raw_type = '';

    /**
     * Build a result from an array of known keys.
     *
     * @param array $data Result fields.
     */
    public function __construct( array $data = array() )
    {
        $this->ok          = ! empty( $data['ok'] );
        $this->otp_id      = isset( $data['otp_id'] ) ? (string) $data['otp_id'] : '';
        $this->channel     = isset( $data['channel'] ) ? (string) $data['channel'] : '';
        $this->masked      = isset( $data['masked'] ) ? (string) $data['masked'] : '';
        $this->matched     = ! empty( $data['matched'] );
        $this->status      = isset( $data['status'] ) ? (string) $data['status'] : '';
        $this->error       = isset( $data['error'] ) ? (string) $data['error'] : '';
        $this->retry_after = isset( $data['retry_after'] ) ? max( 0, (int) $data['retry_after'] ) : 0;
        $this->raw_type    = isset( $data['raw_type'] ) ? (string) $data['raw_type'] : '';
    }

    /**
     * A successful result.
     *
     * @param array $data Result fields.
     * @return self
     */
    public static function success( array $data = array() ): self
    {
        $data['ok'] = true;

        return new self( $data );
    }

    /**
     * A failed result.
     *
     * @param string $error       Plugin error code.
     * @param int    $retry_after Seconds to wait before retrying.
     * @param string $raw_type    Provider's error type.
     * @return self
     */
    public static function failure( string $error, int $retry_after = 0, string $raw_type = '' ): self
    {
        return new self(
            array(
                'error'       => $error,
                'retry_after' => $retry_after,
                'raw_type'    => $raw_type,
            )
        );
    }
}
