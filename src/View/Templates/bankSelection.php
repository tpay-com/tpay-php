<link rel="stylesheet" type="text/css" href="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['static_files_url'])); ?>View/Styles/style.css"/>
<div class="tpay-insidebg" id="main-payment">
    <div class="tpay-header-wrapper">
        <div class="tpay-header-logo">
            <img class="tpay-logo" src="https://tpay.com/img/banners/tpay_logo_white.svg"/>
        </div>
        <div class="tpay-header-belt"></div>
    </div>
    <div id="groups_v" class="tpay-panel-inside-content">
        <div id="bank-selection-form" class="tpay-groups-wrapper">
            <?php if (true === $data['small_list']) { ?>
                <select name="bank_list" id="tpay-bank-list" onchange="changeOption()" class="tpay-select"></select>
            <?php } ?>
        </div>
        <?php if (isset($data['form'])) {
            echo $data['form'];
        } ?>
    </div>
</div>

<script>
    var s = document.createElement('script'),
        bank_selection_form = document.getElementById('bank-selection-form'),
        changeBank = function (bank_id) {
            var input = document.getElementById('tpay-channel-input'),
                bank_block = document.getElementById('bank-' + bank_id),
                active_bank_blocks = document.getElementsByClassName('tpay-active');

            input.value = bank_id;

            if (active_bank_blocks.length > 0) {
                active_bank_blocks[0].className = active_bank_blocks[0].className.replace('tpay-active', '');
            }
            if (bank_block !== null) {
                bank_block.className = bank_block.className + ' tpay-active';
            }
        },
        changeOption = function () {
            document.getElementById('tpay-channel-input').value = document.getElementById('tpay-bank-list').value;
        };
    s.src = 'https://secure.tpay.com/groups-<?php echo (int) $data['merchant_id'], (int) $data['online_only']; ?>.js';
    s.onload = function () {
        var main = document.createDocumentFragment(),
            rest = document.createDocumentFragment(),
            i,
            others = [157, 106, 109, 148, 104],
            group,
            id,
            option,
            bankList;

        if (typeof tr_groups !== 'object' || tr_groups === null) {
            return;
        }
        <?php if (false === $data['small_list']) { ?>
        clearNode(bank_selection_form);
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
        <?php } else { ?>
        bankList = document.getElementById('tpay-bank-list');
        clearNode(bankList);
        for (i in tr_groups) {
            if (!Object.prototype.hasOwnProperty.call(tr_groups, i)) {
                continue;
            }
            group = tr_groups[i];
            id = parseInt(group[0], 10);
            if (isNaN(id)) {
                continue;
            }
            option = getBankOption(id, group[1]);
            main.appendChild(option);
        }
        bankList.appendChild(main);
        <?php } ?>
    };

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

    function getBankOption(groupId, groupName) {
        var option = document.createElement('option');

        option.value = String(groupId);
        option.textContent = String(groupName);

        return option;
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
