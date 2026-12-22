<link rel="stylesheet" type="text/css" href="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['static_files_url'])); ?>View/Styles/style.css"/>
<div class="tpay-insidebg" id="main-payment">
    <div id="groups_v" class="tpay-panel-inside-content">
        <div id="bank-selection-form" class="tpay-groups-wrapper"></div>
        <input type="hidden" name="tpay-selected-group" id="tpay-selected-group">
        <?php if (true === $data['show_regulations_checkbox']) { ?>
            <div class="tpay-amPmCheckbox">
                <input id="tpay-accept-tos-checkbox" type="checkbox" name="tpay-tos" value="0">
                <label for="tpay-accept-tos-checkbox" class="tpay-info-label">
                    <?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('accept')); ?> <a href="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['regulation_url'])); ?>"
                                                   target="_blank" rel="noreferrer noopener"><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('regulations_url')); ?></a>
                    <?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('regulations')); ?>
                </label>
            </div>
        <?php } ?>
    </div>
</div>

<script>
    var s = document.createElement('script'),
        bank_selection_form = document.getElementById('bank-selection-form'),
        changeBank = function (bank_id) {
            var input = document.getElementById('tpay-selected-group'),
                bank_block = document.getElementById('bank-' + bank_id),
                active_bank_blocks = document.getElementsByClassName('tpay-active');

            input.value = bank_id;

            if (active_bank_blocks.length > 0) {
                active_bank_blocks[0].className = active_bank_blocks[0].className.replace('tpay-active', '');
            }
            if (bank_block !== null) {
                bank_block.className = bank_block.className + ' tpay-active';
            }
        };
    s.src = 'https://secure.tpay.com/groups-<?php echo (int) $data['merchant_id'], (int) $data['online_only']; ?>.js';
    s.onload = function () {
        var main = document.createDocumentFragment(),
            rest = document.createDocumentFragment(),
            i,
            others = [157, 106, 109, 148, 104],
            group,
            id;

        clearNode(bank_selection_form);
        if (typeof tr_groups !== 'object' || tr_groups === null) {
            return;
        }
        for (i in tr_groups) {
            if (!Object.prototype.hasOwnProperty.call(tr_groups, i)) {
                continue;
            }
            group = tr_groups[i];
            id = parseInt(group[0], 10);
            if (isNaN(id)) {
                continue;
            }
            (inArray(id, others) === false ? main : rest).appendChild(getBankTile(id, group[1], group[3]));
        }
        bank_selection_form.appendChild(main);
        bank_selection_form.appendChild(rest);
    };

    if (document.getElementById('tpay-accept-tos-checkbox')) {
        var regulation_checkbox = document.getElementById('tpay-accept-tos-checkbox');
        regulation_checkbox.onchange = function () {
            regulation_checkbox.value = (this.checked) ? 1 : 0;
        };
    }

    function clearNode(node) {
        while (node.firstChild) {
            node.removeChild(node.firstChild);
        }
    }

    function isSafeLogoUrl(url) {
        return typeof url === 'string' && /^https:\/\/([a-z0-9\-]+\.)*tpay\.com\/[^\s"'<>]*$/i.test(url);
    }

    function getBankTile(groupId, groupName, logoSrc) {
        var holder = document.createElement('div'),
            name = document.createElement('div'),
            logoHolder = document.createElement('div'),
            logo;

        holder.className = 'tpay-group-holder tpay-with-logo';
        holder.id = 'bank-' + groupId;
        holder.onclick = function () {
            changeBank(groupId);
        };
        name.className = 'tpay-group-name';
        name.textContent = String(groupName);
        logoHolder.className = 'tpay-group-logo-holder';
        if (isSafeLogoUrl(logoSrc)) {
            logo = document.createElement('img');
            logo.className = 'tpay-group-logo';
            logo.src = logoSrc;
            logo.alt = String(groupName);
            logoHolder.appendChild(logo);
        }
        holder.appendChild(name);
        holder.appendChild(logoHolder);

        return holder;
    }

    function inArray(needle, haystack) {
        var length = haystack.length;
        for (var i = 0; i < length; i++) {
            if (haystack[i] == needle) return true;
        }
        return false;
    }

    document.getElementsByTagName('head')[0].appendChild(s);
</script>
