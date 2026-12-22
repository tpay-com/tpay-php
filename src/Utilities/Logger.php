<?php

namespace Tpay\OriginApi\Utilities;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class Logger
{
    /** @var null|LoggerInterface */
    private static $logger;

    /**
     * Enable logging into files (FileLogger). File logging is disabled by default since 3.0.0.
     * Use Logger::setLogPath() to store logs outside the web root (recommended).
     *
     * @throws TException
     */
    public static function enableLogging()
    {
        if (null !== self::$logger && !(self::$logger instanceof NullLogger)) {
            throw new TException('Logging is already enabled');
        }

        self::$logger = new FileLogger(null);
    }

    public static function disableLogging()
    {
        self::$logger = new NullLogger();
    }

    /**
     * @param mixed $logger
     *
     * @throws TException
     */
    public static function setLogger($logger)
    {
        if (false === ($logger instanceof LoggerInterface)) {
            $type = is_object($logger) ? get_class($logger) : gettype($logger);
            throw new TException(sprintf('%s is not instance of LoggerInterface', $type));
        }

        self::$logger = $logger;
    }

    /**
     * Enable logging into files stored in the given directory (should be outside the web root)
     *
     * @param null|string $logPath
     */
    public static function setLogPath($logPath = null)
    {
        self::$logger = new FileLogger($logPath);
    }

    /**
     * Returns the configured logger. Without explicit configuration nothing is logged (NullLogger):
     * the library never writes log files by default.
     *
     * @return LoggerInterface
     */
    public static function getLogger()
    {
        if (null === self::$logger) {
            self::$logger = new NullLogger();
        }

        return self::$logger;
    }

    /**
     * Safety net masking sensitive values in already formatted log text
     * (print_r() "[key] => value", JSON "key":"value" and query string key=value notations)
     *
     * @param string $text
     *
     * @return string
     */
    public static function redact($text)
    {
        if (!is_string($text) || '' === $text) {
            return $text;
        }
        $keys = implode('|', array_map(function ($key) {
            return preg_quote($key, '/');
        }, Util::SENSITIVE_LOG_KEYS));

        $patterns = [
            // print_r: [key] => value (until end of line)
            '/(\[(?:'.$keys.')\] => )(?!Array\s*$)[^\r\n]*/im' => '$1'.Util::REDACTED,
            // JSON: "key":"value" / "key":123
            '/("(?:'.$keys.')"\s*:\s*)("(?:[^"\\\\]|\\\\.)*"|[0-9.\-]+)/i' => '$1"'.Util::REDACTED.'"',
            // query string / form encoded: key=value
            '/((?:^|[?&\s])(?:'.$keys.')=)[^&\s]*/im' => '$1'.Util::REDACTED,
        ];

        foreach ($patterns as $pattern => $replacement) {
            $redacted = preg_replace($pattern, $replacement, $text);
            if (null !== $redacted) {
                $text = $redacted;
            }
        }

        return $text;
    }

    /**
     * @param string $title
     * @param string $text
     * @param string $logLevel
     */
    public static function log($title, $text, $logLevel = 'info')
    {
        $ip = (isset($_SERVER['REMOTE_ADDR'])) ? $_SERVER['REMOTE_ADDR'] : 'Empty server REMOTE_ADDR';
        $content = [
            'ip' => $ip,
            'title' => $title,
            'date' => date('Y-m-d H:i:s'),
            'message' => self::redact($text),
            'logLevel' => $logLevel,
        ];

        self::getLogger()->log($logLevel, self::encode($content));
    }

    /**
     * @param string $text
     *
     * @throws TException
     *
     * @deprecated 3.0.0
     */
    public static function logLine($text)
    {
        $redacted = self::redact((string) $text);
        $logger = self::getLogger();
        if (method_exists($logger, 'logLine')) {
            $logger->logLine($redacted);
        } else {
            $logger->info($redacted);
        }
    }

    /**
     * JSON log entry; invalid UTF-8 is replaced (PHP >= 7.2) and an entry that cannot be encoded is still logged.
     *
     * @return string
     */
    private static function encode(array $content)
    {
        $flags = defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0;
        $json = json_encode($content, $flags);
        if (false === $json) {
            $content['title'] = is_string($content['title']) ? $content['title'] : '';
            $content['message'] = '[message could not be encoded]';
            $json = json_encode($content, $flags | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }

        return false === $json ? '{"message":"[message could not be encoded]"}' : $json;
    }
}
