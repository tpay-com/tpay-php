<?php

namespace Tpay\OriginApi\Utilities;

class ServerValidator
{
    const REMOTE_ADDRESS = 'REMOTE_ADDR';
    const FORWARDER_ADDRESS = 'HTTP_X_FORWARDED_FOR';

    /** @var bool */
    private $validateForwardedIP;

    /** @var bool */
    private $validateServerIP;

    /** @var array<string> */
    private $secureIP;

    /** @var array<string> */
    private $trustedProxies;

    /**
     * @param bool          $validateServerIP
     * @param bool          $validateForwardedIP
     * @param array<string> $secureIP            Tpay notification servers
     * @param array<string> $trustedProxies      YOUR reverse proxies / CDN (IP or CIDR); X-Forwarded-For is used only
     *                                           when REMOTE_ADDR is one of them
     */
    public function __construct($validateServerIP, $validateForwardedIP, array $secureIP, array $trustedProxies = [])
    {
        $this->validateServerIP = $validateServerIP;
        $this->validateForwardedIP = $validateForwardedIP;
        $this->secureIP = $secureIP;
        $this->trustedProxies = $trustedProxies;
    }

    /**
     * Check if request is called from secure tpay server
     *
     * @return bool
     */
    public function isValid()
    {
        if (!$this->validateServerIP) {
            return true;
        }

        $remoteIP = $this->getServerValue(static::REMOTE_ADDRESS);

        if (is_null($remoteIP)) {
            return false;
        }

        if ($this->checkIP($remoteIP)) {
            return true;
        }

        if (!$this->validateForwardedIP) {
            return false;
        }

        // X-Forwarded-For is used only for requests from a trusted proxy
        if (!$this->isTrustedProxy($remoteIP)) {
            return false;
        }

        $clientIP = $this->getClientIpFromForwardedFor($this->getServerValue(static::FORWARDER_ADDRESS));

        return null !== $clientIP && $this->checkIP($clientIP);
    }

    /**
     * Check if IP address matches IP or CIDR range (IPv4 and IPv6)
     *
     * @param string $ip
     * @param string $range
     *
     * @return bool
     */
    public static function ipMatches($ip, $range)
    {
        $parts = explode('/', $range, 2);
        $ipBinary = @inet_pton($ip);
        $rangeBinary = @inet_pton($parts[0]);

        if (false === $ipBinary || false === $rangeBinary || strlen($ipBinary) !== strlen($rangeBinary)) {
            return false;
        }

        $maxBits = strlen($ipBinary) * 8;
        if (!isset($parts[1])) {
            $bits = $maxBits;
        } elseif (1 === preg_match('/^[0-9]{1,3}$/', $parts[1]) && (int) $parts[1] <= $maxBits) {
            $bits = (int) $parts[1];
        } else {
            return false;
        }

        $fullBytes = (int) floor($bits / 8);
        if (0 !== strncmp($ipBinary, $rangeBinary, $fullBytes)) {
            return false;
        }

        $remainingBits = $bits % 8;
        if (0 === $remainingBits) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($ipBinary[$fullBytes]) & $mask) === (ord($rangeBinary[$fullBytes]) & $mask);
    }

    /**
     * Returns the right-most address of X-Forwarded-For which is not one of trusted proxies
     * (the address which connected to our first trusted proxy)
     *
     * @param null|string $forwardedFor
     *
     * @return null|string
     */
    private function getClientIpFromForwardedFor($forwardedFor)
    {
        if (!is_string($forwardedFor) || '' === trim($forwardedFor)) {
            return;
        }

        $addresses = array_reverse(array_map('trim', explode(',', $forwardedFor)));
        foreach ($addresses as $address) {
            if (false === filter_var($address, FILTER_VALIDATE_IP)) {
                return;
            }
            if (!$this->isTrustedProxy($address)) {
                return $address;
            }
        }
    }

    /**
     * @param string $ip
     *
     * @return bool
     */
    private function isTrustedProxy($ip)
    {
        foreach ($this->trustedProxies as $trustedProxy) {
            if (static::ipMatches($ip, (string) $trustedProxy)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get value from $_SERVER array if exists
     *
     * @param string $name
     *
     * @return null|string
     */
    private function getServerValue($name)
    {
        if (isset($_SERVER[$name]) && is_string($_SERVER[$name])) {
            return $_SERVER[$name];
        }
    }

    /**
     * Validate if $ip is secure
     *
     * @param string $ip
     *
     * @return bool
     */
    private function checkIP($ip)
    {
        return in_array($ip, $this->secureIP, true);
    }
}
