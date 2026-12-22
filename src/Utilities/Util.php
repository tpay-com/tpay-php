<?php

namespace Tpay\OriginApi\Utilities;

use Exception;
use Throwable;

/**
 * Utility class which helps with:
 *  - parsing template files
 *  - log library operations
 *  - handle POST array
 */
class Util
{
    const REMOTE_ADDR = 'REMOTE_ADDR';

    /** Value used in logs instead of secrets, card tokens, BLIK codes and personal data */
    const REDACTED = '[REDACTED]';

    /**
     * Keys (case-insensitive) whose values are never written to logs.
     * Whole sub-arrays are masked (e.g. BLIK "alias" list, "msg_value").
     */
    const SENSITIVE_LOG_KEYS = [
        'api_password',
        'apipass',
        'password',
        'pass',
        'api_key',
        'apikey',
        'key',
        'cli_auth',
        'card',
        'carddata',
        'card_data',
        'code',
        'blik_code',
        'alias',
        'aliases',
        'msg_value',
        'email',
        'tr_email',
        'result_email',
        'client_email',
        'name',
        'client_name',
        'address',
        'city',
        'zip',
        'phone',
        'payer_ip',
        'payer_user_agent',
        'tfcodetocheck',
        'tfhash',
        'k_numer',
        'k_nazwa',
        'rsa_key',
        'verification_code',
    ];

    static $lang = 'en';
    static $libraryPath;

    /**
     * Master switch for the library logging. Logs are passed to the logger configured in Logger
     * (Logger::setLogger(), Logger::enableLogging(), Logger::setLogPath() or Util::$customLogPatch).
     * Since 3.0.0 no log file is written unless file logging is enabled explicitly.
     */
    static $loggingEnabled = true;

    /** Setting this path enables file logging into this directory (it should be outside the web root) */
    static $customLogPatch;

    /** Override to set your own templates directory. You can modify the library templates copied to your custom path */
    static $customTemplateDirectory;

    /** @var bool guards against recursive logging (e.g. TException thrown by a failing logger) */
    private static $logInProgress = false;

    /**
     * Parse template file
     *
     * @param string $templateFileName filename
     * @param array  $data
     *
     * @return string
     */
    public static function parseTemplate($templateFileName, $data = [])
    {
        if (!is_string($templateFileName) || 1 !== preg_match('/^[A-Za-z0-9_-]+$/D', $templateFileName)) {
            throw new TException('Invalid template file name');
        }
        if (is_null(static::$libraryPath)) {
            $data['static_files_url'] = static::getDefaultStaticFilesUrl();
        } else {
            $data['static_files_url'] = static::$libraryPath;
        }
        if (is_null(static::$customTemplateDirectory)) {
            $templateDirectory = dirname(__FILE__).'/../View/Templates/';
        } else {
            $templateDirectory = static::$customTemplateDirectory;
        }
        $lang = new Lang();
        $lang->setLang(static::$lang);

        $obLevel = ob_get_level();
        ob_start();
        try {
            if (file_exists($templateDirectory.$templateFileName.'.phtml')) {
                include $templateDirectory.$templateFileName.'.phtml';
            }

            if (file_exists($templateDirectory.$templateFileName.'.php')) {
                include $templateDirectory.$templateFileName.'.php';
            }

            return (string) ob_get_clean();
        } catch (Exception $exception) {
            while (ob_get_level() > $obLevel) {
                ob_end_clean();
            }

            throw $exception;
        } catch (Throwable $error) {
            while (ob_get_level() > $obLevel) {
                ob_end_clean();
            }

            throw $error;
        }
    }

    /**
     * Escape value for HTML text and (quoted) HTML attribute context
     *
     * @param mixed $value
     *
     * @return string
     */
    public static function escapeHtml($value)
    {
        if (is_bool($value)) {
            $value = $value ? '1' : '';
        }
        if (!is_scalar($value) && !is_null($value)) {
            return '';
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Encode value as a JavaScript literal (string literal including quotes) safe to embed in a <script> block
     * and in an HTML attribute (event handler)
     *
     * @param mixed $value
     *
     * @return string
     */
    public static function escapeJs($value)
    {
        if (!is_scalar($value) && !is_null($value)) {
            $value = '';
        }
        $encoded = json_encode(
            is_null($value) ? '' : (string) $value,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
        );

        return false === $encoded ? '""' : $encoded;
    }

    /** Restrict dynamic URLs to HTTP(S) or relative paths before encoding for HTML/JavaScript. */
    public static function sanitizeUrl($value)
    {
        if (!is_string($value)) {
            return '';
        }
        $probe = preg_replace('/[\x00-\x20\x7F]+/', '', $value);
        if (null === $probe
            || 0 === strpos($probe, '//')
            || 0 === strpos($probe, '/\\')
            || 0 === strpos($probe, '\\')
        ) {
            return '';
        }
        if (1 === preg_match('/^([a-z][a-z0-9+.-]*):/i', $probe, $matches)
            && !in_array(strtolower($matches[1]), ['http', 'https'], true)) {
            return '';
        }

        return $value;
    }

    /**
     * Default URL of the library static files, used when Util::$libraryPath is not set.
     * Root-relative path built from the path part of REQUEST_URI. Setting Util::$libraryPath is recommended.
     *
     * @return string
     */
    public static function getDefaultStaticFilesUrl()
    {
        $requestUri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
        // drop query string and fragment
        $path = preg_replace('/[?#].*$/s', '', $requestUri);
        // normalize whitespace / control characters and "\" as browsers do
        $path = preg_replace('/[\x00-\x20\x7F]+/', '', $path);
        $path = str_replace('\\', '/', $path);
        // collapse leading slashes
        $path = '/'.ltrim($path, '/');

        return $path.'/../../src/';
    }

    /**
     * Replace values of sensitive keys (API passwords, card tokens, BLIK codes, personal data) with a placeholder
     *
     * @param mixed $data
     *
     * @return mixed
     */
    public static function maskSensitiveData($data)
    {
        if (!is_array($data)) {
            return $data;
        }
        $sensitiveKeys = array_flip(static::SENSITIVE_LOG_KEYS);
        foreach ($data as $key => $value) {
            if (is_string($key) && isset($sensitiveKeys[strtolower($key)])) {
                $data[$key] = static::REDACTED;
            } elseif (is_array($value)) {
                $data[$key] = static::maskSensitiveData($value);
            }
        }

        return $data;
    }

    /**
     * Save text to log with details.
     * Logging never throws and never recurses (a failing logger must not break payment processing).
     *
     * @param string $title action name
     * @param string $text  text to save
     */
    public static function log($title, $text)
    {
        if (false === self::$loggingEnabled || self::$logInProgress) {
            return;
        }

        self::$logInProgress = true;
        try {
            if (self::$customLogPatch) {
                Logger::setLogPath(self::$customLogPatch);
            }

            Logger::log($title, $text);
        } catch (Exception $exception) {
            error_log('Tpay library: unable to write log entry ('.get_class($exception).')');
        }
        self::$logInProgress = false;
    }

    /**
     * Save one line to log file
     *
     * @param string $text text to save
     *
     * @throws TException
     *
     * @deprecated 3.0.0
     */
    public static function logLine($text)
    {
        if (false === self::$loggingEnabled || self::$logInProgress) {
            return;
        }

        self::$logInProgress = true;
        try {
            if (self::$customLogPatch) {
                Logger::setLogPath(self::$customLogPatch);
            }

            Logger::logLine(Logger::redact($text));
        } catch (Exception $exception) {
            error_log('Tpay library: unable to write log entry ('.get_class($exception).')');
        }
        self::$logInProgress = false;
    }

    /**
     * @param float|int $number
     * @param int       $decimals
     *
     * @return string
     */
    public static function numberFormat($number, $decimals = 2)
    {
        return number_format($number, $decimals, '.', '');
    }

    /**
     * Get value from $_POST array.
     * If not exists return false
     *
     * @param string $name
     * @param string $type variable type
     *
     * @throws TException
     */
    public static function post($name, $type)
    {
        if (!isset($_POST[$name])) {
            return false;
        }
        $val = $_POST[$name];
        if ('int' === $type) {
            $val = (int) $val;
        } elseif ('float' === $type) {
            $val = (float) $val;
        } elseif ('string' === $type) {
            $val = (string) $val;
        } elseif ('array' === $type) {
            $val = (array) $val;
        } else {
            throw new TException('Undefined $_POST variable type');
        }

        return $val;
    }

    public function setLanguage($lang)
    {
        static::$lang = $lang;

        return $this;
    }

    /**
     * Set custom library path
     *
     * @param string $path
     *
     * @return $this
     */
    public function setPath($path)
    {
        static::$libraryPath = $path;

        return $this;
    }
}
