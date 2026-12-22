<?php

namespace Tpay\OriginApi\Notifications;

use Tpay\OriginApi\Dictionaries\CardDictionary;
use Tpay\OriginApi\PaymentCard;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;
use Tpay\OriginApi\Validators\PaymentTypes\PaymentTypeCard;
use Tpay\OriginApi\Validators\PaymentTypes\PaymentTypeCardDeregister;

class CardNotificationHandler extends PaymentCard
{
    /**
     * Check cURL request from tpay server after payment.
     * Checks server IP, required fields and "sign" before confirming the notification to Tpay.
     * Display information to prevent sending repeated notifications.
     *
     * @throws TException
     */
    public function handleNotification()
    {
        /** @var string $notificationType */
        $notificationType = Util::post('type', CardDictionary::STRING);

        if (CardDictionary::SALE === $notificationType) {
            $response = $this->getResponse(new PaymentTypeCard());
        } elseif (CardDictionary::DEREGISTER === $notificationType) {
            $response = $this->getResponse(new PaymentTypeCardDeregister());
        } else {
            throw new TException('Unknown notification type');
        }
        if (true === $this->validateServerIP && false === $this->isTpayServer()) {
            throw new TException('Request is not from secure server');
        }

        // verify "sign" on raw POST values
        $this->validateCardNotificationSign($_POST);
        Util::log('Card notification', "Verified params: \n".print_r(Util::maskSensitiveData($response), true));

        echo json_encode([CardDictionary::RESULT => '1']);

        if ((CardDictionary::SALE === $notificationType && 'correct' === $response['status'])
            || CardDictionary::DEREGISTER === $notificationType
        ) {
            if (isset($response[CardDictionary::CLIAUTH])) {
                $this->setClientToken($response[CardDictionary::CLIAUTH]);
            }
        } else {
            throw new TException('Incorrect payment');
        }

        return $response;
    }
}
