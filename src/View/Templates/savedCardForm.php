<link rel="stylesheet" type="text/css" href="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['static_files_url'])); ?>View/Styles/style.css"/>
<div class="tpay-insidebg" id="main-payment">
    <div class="tpay-header-wrapper">
        <div class="tpay-header-logo">
            <img class="tpay-logo" src="https://tpay.com/img/banners/tpay_logo_white.svg"/>
        </div>
        <div class="tpay-header-belt"></div>
    </div>
    <div class="tpay-panel-inside-content">
        <?php if (!empty($data['userCards'])) { ?>
            <form method="post"
                  id="saved_card_payment_form"
                  name="saved_card_payment_form"
                  class="tpay-cards-choice"
                  action="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['payment_redirect_path'])); ?>"
            >
                <div id="saved_card_payment" style="visibility: visible">
                    <?php
                    foreach ($data['userCards'] as $card) { ?>
                        <div>
                            <input type="radio" name="savedId"
                                   id="cardN<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($card['cardId']); ?>"
                                   value="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($card['cardId']); ?>"/>
                            <label for="cardN<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($card['cardId']); ?>"><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('saved_card_label'));
                        echo Tpay\OriginApi\Utilities\Util::escapeHtml($card['shortCode']);
                        if (isset($card['vendor'])) { ?>
                                    <div id="saved_icon" class="tpay-<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($card['vendor']); ?>-icon"></div>
                                <?php } ?>
                            </label>
                        </div>
                    <?php } ?>
                </div>
                <div class="tpay-new-card-section">
                    <input type="radio" name="savedId" id="newCard" value="new"/>
                    <label for="newCard"> <?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('new_card_label')); ?></label>
                </div>
            </form>
            <div id="card_form" style="display: none">
                <?php echo $data['new_card_form']; ?>
            </div>
        <?php } else {
            echo $data['new_card_form'];
        } ?>
        <div class="tpay-amPmCheckbox">
            <input id="tpay-cards-accept-regulations-checkbox" type="checkbox" name="regulations" value="0">
            <label for="tpay-cards-accept-regulations-checkbox" class="tpay-info-label">
                <?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('accept')); ?> <a href="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['regulation_url'])); ?>"
                                               target="_blank" rel="noopener noreferrer"><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('regulations_url')); ?></a>
                <?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('regulations')); ?>
            </label>
        </div>
        <div class="tpay-buttons-holder">
            <div id="loading_scr" style="display:none">
                <img src="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['static_files_url'])); ?>View/Images/loading.gif"
                     style="vertical-align: middle;"/><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('processing')); ?>
            </div>
            <input class="tpay-pay-button" id="card_continue_btn" type="submit" value="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('pay')); ?>"/>
        </div>
    </div>
</div>
