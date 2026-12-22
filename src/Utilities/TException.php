<?php

namespace Tpay\OriginApi\Utilities;

use Exception;

class TException extends Exception
{
    /**
     * File, line and the call stack are written only to the library log (available via getFile(), getLine(),
     * getTrace()).
     *
     * @param string $message error message
     * @param int    $code    error code
     */
    public function __construct($message, $code = 0)
    {
        parent::__construct((string) $message, (int) $code);
        Util::log(
            'TException',
            $message.' in file '.$this->getFile().' line: '.$this->getLine()."\n\n".$this->getTraceWithoutArguments()
        );
        $this->message = $code.' : '.$message;
    }

    /** @return string */
    private function getTraceWithoutArguments()
    {
        $lines = [];
        foreach ($this->getTrace() as $index => $frame) {
            $lines[] = sprintf(
                '#%d %s(%s): %s%s%s()',
                $index,
                isset($frame['file']) ? $frame['file'] : '[internal function]',
                isset($frame['line']) ? $frame['line'] : '',
                isset($frame['class']) ? $frame['class'] : '',
                isset($frame['type']) ? $frame['type'] : '',
                isset($frame['function']) ? $frame['function'] : ''
            );
        }

        return implode("\n", $lines);
    }
}
