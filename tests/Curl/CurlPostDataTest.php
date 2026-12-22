<?php

namespace Tpay\OriginApi\Tests\Curl;

use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Tpay\OriginApi\Curl\Curl;
use Tpay\OriginApi\Utilities\TException;

class CurlPostDataTest extends TestCase
{
    public function testArrayPostDataIsCopied()
    {
        $curl = (new Curl())->setPostData(['title' => 'TR-1', 'amount' => '10.00']);

        $this->assertSame(['title' => 'TR-1', 'amount' => '10.00'], $this->getPostData($curl));
    }

    public function testJsonObjectStringPostDataIsDecodedAndCopied()
    {
        $curl = (new Curl())->setPostData('{"title":"TR-1","amount":"10.00"}');

        $this->assertSame(['title' => 'TR-1', 'amount' => '10.00'], $this->getPostData($curl));
    }

    /**
     * @dataProvider provideInvalidPostData
     *
     * @param mixed $postData
     */
    public function testInvalidPostDataIsRejected($postData)
    {
        $curl = new Curl();

        try {
            $curl->setPostData($postData);
            $this->fail('TException expected');
        } catch (TException $exception) {
            $this->assertSame('0 : Parameters are not php or json array', $exception->getMessage());
        }
        $this->assertSame([], $this->getPostData($curl));
    }

    public static function provideInvalidPostData()
    {
        return [
            'not json' => ['title=TR-1'],
            'json scalar' => ['"TR-1"'],
            'integer' => [5],
        ];
    }

    /** @return array */
    private function getPostData(Curl $curl)
    {
        $property = new ReflectionProperty(Curl::class, 'postData');
        $property->setAccessible(true);

        return $property->getValue($curl);
    }
}
