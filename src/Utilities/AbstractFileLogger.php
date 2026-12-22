<?php

namespace Tpay\OriginApi\Utilities;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

/**
 * File logging with 0600 permissions, sensitive data redaction, log forging protection and size-based rotation.
 */
abstract class AbstractFileLogger extends AbstractLogger implements LoggerInterface
{
    const FILE_PERMISSIONS = 0600;
    const DEFAULT_MAX_FILE_SIZE = 10485760;
    const MAX_ROTATED_FILES = 5;

    /** @var null|string */
    protected $logFilePath;

    /** @var int maximum size of a single log file in bytes before rotation (0 disables rotation) */
    protected $maxFileSize = self::DEFAULT_MAX_FILE_SIZE;

    /**
     * @param null|string $logFilePath
     * @param int         $maxFileSize
     */
    public function __construct($logFilePath = null, $maxFileSize = self::DEFAULT_MAX_FILE_SIZE)
    {
        if (is_string($logFilePath) && '' !== trim($logFilePath)) {
            $this->logFilePath = rtrim($logFilePath, '/\\').DIRECTORY_SEPARATOR;
        } else {
            $this->logFilePath = null;
        }
        $this->setMaxFileSize($maxFileSize);
    }

    /**
     * Maximum log file size in bytes before rotation (0 disables rotation).
     *
     * @param int $maxFileSize
     *
     * @return $this
     */
    public function setMaxFileSize($maxFileSize)
    {
        $this->maxFileSize = is_int($maxFileSize) && $maxFileSize >= 0 ? $maxFileSize : self::DEFAULT_MAX_FILE_SIZE;

        return $this;
    }

    /** @return int */
    public function getMaxFileSize()
    {
        return $this->maxFileSize;
    }

    /**
     * @param string $text
     *
     * @throws TException
     *
     * @deprecated 3.0.0
     */
    public function logLine($text)
    {
        $this->checkLogFile();
        file_put_contents($this->getLogPath(), self::singleLine(Logger::redact((string) $text)).PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /**
     * PSR-3 log writer shared by the PSR-3 v1/v2 and v3 signatures.
     *
     * @param mixed $level
     * @param mixed $message
     *
     * @throws TException
     */
    protected function writeLogEntry($level, $message, array $context = [])
    {
        $messageStr = (is_scalar($message) || (is_object($message) && method_exists($message, '__toString')))
            ? (string) $message
            : '';

        $content = '' !== $messageStr ? json_decode($messageStr, true) : null;
        if (!is_array($content) || !array_key_exists('message', $content)) {
            $levelLabel = is_scalar($level) && '' !== (string) $level ? strtoupper((string) $level) : 'INFO';
            $content = [
                'title' => 'Raw log entry ['.$levelLabel.']',
                'date' => date('Y-m-d H:i:s'),
                'ip' => (isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']))
                    ? $_SERVER['REMOTE_ADDR']
                    : 'unknown',
                'message' => Logger::redact($this->interpolateContext($messageStr, $context)),
            ];
        }

        $logText = PHP_EOL.'===========================';
        $logText .= PHP_EOL.self::singleLine(self::field($content, 'title'));
        $logText .= PHP_EOL.'===========================';
        $logText .= PHP_EOL.self::singleLine(self::field($content, 'date'));
        $logText .= PHP_EOL.'ip: '.self::singleLine(self::field($content, 'ip'));
        $logText .= PHP_EOL;
        $logText .= self::multiLine(self::field($content, 'message'));
        $logText .= PHP_EOL;

        $this->checkLogFile();
        file_put_contents($this->getLogPath(), $logText, FILE_APPEND | LOCK_EX);
    }

    /**
     * PSR-3 placeholder interpolation with sensitive context masking.
     *
     * @param string $message
     *
     * @return string
     */
    protected function interpolateContext($message, array $context)
    {
        if (empty($context) || false === strpos($message, '{')) {
            return $message;
        }
        $masked = Util::maskSensitiveData($context);
        $replace = [];
        foreach ($masked as $key => $val) {
            if (!is_string($key)) {
                continue;
            }
            if (is_null($val) || is_scalar($val) || (is_object($val) && method_exists($val, '__toString'))) {
                $replace['{'.$key.'}'] = (string) $val;
            } elseif (is_array($val)) {
                $encoded = json_encode($val);
                $replace['{'.$key.'}'] = is_string($encoded) ? $encoded : '[array]';
            }
        }

        return strtr($message, $replace);
    }

    /** @return string */
    protected function getLogPath()
    {
        $logFileName = sprintf('log_%s.log', date('Y-m-d'));

        if (null !== $this->logFilePath) {
            $logPath = rtrim($this->logFilePath, '/\\').DIRECTORY_SEPARATOR.$logFileName;
        } else {
            $logPath = sprintf('%s/../Logs/%s', __DIR__, $logFileName);
        }

        return $logPath;
    }

    /** @throws TException */
    protected function checkLogFile()
    {
        $logFilePath = $this->getLogPath();
        clearstatcache(true, $logFilePath);

        if ($this->maxFileSize > 0 && file_exists($logFilePath)) {
            $currentSize = @filesize($logFilePath);
            if (is_int($currentSize) && $currentSize >= $this->maxFileSize) {
                $this->rotateLogFile($logFilePath);
                clearstatcache(true, $logFilePath);
            }
        }

        $newFile = !file_exists($logFilePath);
        if ($newFile) {
            // create the file with owner-only permissions before any content is written
            $previousUmask = umask(0077);
            @touch($logFilePath);
            umask($previousUmask);
        }

        if (!file_exists($logFilePath) || !is_writable($logFilePath)) {
            throw new TException('Unable to create or write the log file');
        }
        if (self::FILE_PERMISSIONS !== (fileperms($logFilePath) & 0777)) {
            @chmod($logFilePath, self::FILE_PERMISSIONS);
            clearstatcache(true, $logFilePath);
            if ('\\' !== DIRECTORY_SEPARATOR && self::FILE_PERMISSIONS !== (fileperms($logFilePath) & 0777)) {
                throw new TException('Unable to secure the log file permissions');
            }
        }
        if ($newFile) {
            @file_put_contents($logFilePath, '<?php exit; ?> '.PHP_EOL, FILE_APPEND);
        }
    }

    /**
     * Rotates an oversized log file into bounded backups (.1 .. .5) with 0600 permissions.
     *
     * @param string $logFilePath
     */
    protected function rotateLogFile($logFilePath)
    {
        $oldest = $logFilePath.'.'.self::MAX_ROTATED_FILES;
        if (file_exists($oldest)) {
            @unlink($oldest);
        }
        for ($i = self::MAX_ROTATED_FILES - 1; $i >= 1; --$i) {
            $src = $logFilePath.'.'.$i;
            $dst = $logFilePath.'.'.($i + 1);
            if (file_exists($src)) {
                @rename($src, $dst);
                @chmod($dst, self::FILE_PERMISSIONS);
            }
        }
        if (@rename($logFilePath, $logFilePath.'.1')) {
            @chmod($logFilePath.'.1', self::FILE_PERMISSIONS);
        }
    }

    /**
     * @param string $key
     *
     * @return string
     */
    private static function field(array $content, $key)
    {
        return isset($content[$key]) && is_scalar($content[$key]) ? (string) $content[$key] : '';
    }

    /**
     * Header values must not create new log lines (log forging)
     *
     * @param string $text
     *
     * @return string
     */
    private static function singleLine($text)
    {
        return str_replace(["\r", "\n"], ['\\r', '\\n'], (string) $text);
    }

    /**
     * Message lines are indented, so no line of a message can imitate the entry separator or header
     *
     * @param string $text
     *
     * @return string
     */
    private static function multiLine($text)
    {
        $text = str_replace(["\r\n", "\r"], ["\n", '\\r'], (string) $text);

        return '    '.str_replace("\n", "\n    ", $text);
    }
}
