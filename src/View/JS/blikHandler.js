/**
 * Created by tpay.com
 */

var blikResult, register = 0, attempt = 0, title;
var buttonDiv = document.getElementById('tpayBlikButton');
var loader = document.createElement('img');
loader.src = 'https://tpay.com/wp-content/themes/corpress/assets/images/loading.gif';
loader.style.display = 'none';
if (buttonDiv && buttonDiv.parentNode) {
    buttonDiv.parentNode.insertBefore(loader, buttonDiv.nextSibling);
}
var code = document.getElementById("blikcode");

function showHide(ID, bool) {
    document.getElementById(ID).style.visibility = bool ? "visible" : "hidden";
}

function showT6() {
    showHide("codeFields", true);
    showHide("alias", false);
    showHide("t6InputMsg", false);
    if (code.value !== '') {
        attempt = 2;
    }
}
function checkRegister() {
    var checkbox = document.getElementById("register");
    checkbox.value = checkbox.checked ? 1 : 0;
    register = checkbox.value;
}
function showAliases() {
    var x = document.getElementById("blikSwitch");
    for (var i = 0; i < blikResult.length - 1;) {
        var option = document.createElement("option");
        option.text = blikResult[i];
        option.value = blikResult[i + 1];
        x.add(option);
        i = i + 2
    }
    showHide("alias", true);
}
function ajax(data) {

    var xhr = new XMLHttpRequest();
    xhr.onreadystatechange = function () {
        if (this.readyState === 4 && this.status === 200) {
            blikResult = xhr.responseText.split(",");
        }
    };

    xhr.open("POST", "OneClick.php", true);
    xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
    xhr.send(data);
}
$( document ).ready(function() {
    ajax(('getTitle'));
    setTimeout(function () {
        title = blikResult[0];
    }, 5000);
});


function blikHandler() {
    // call first function and pass in a callback function which
    // first function runs when it has completed
    // the button is hidden, not re-rendered, so its event handlers are kept
    buttonDiv.style.display = 'none';
    loader.style.display = '';
    if (attempt === 0) {
        ajax('tryOneClick&title=' + encodeURIComponent(title));
        setTimeout(function () {
            checkResponse();
        }, 5000);
    } else if (attempt === 1) {
        var e = document.getElementById("blikSwitch");
        var key = e.options[e.selectedIndex].value;
        ajax('aliasKey=' + encodeURIComponent(key) + '&title=' + encodeURIComponent(title));
        setTimeout(function () {
            checkResponse();
        }, 5000);
    } else {
        ajax('code=' + encodeURIComponent(code.value) + '&title=' + encodeURIComponent(title)
            + '&register=' + encodeURIComponent(register));
        setTimeout(function () {
            checkResponse();
        }, 5000);
    }
}
function checkResponse() {
    var i = 0;

    if (blikResult[i] === '1') {
        var form = document.getElementById("blikOneClickForm");
        var message = document.createElement("p");
        message.textContent = "SUKCES!";
        form.textContent = "";
        form.appendChild(message);
    } else if (blikResult[i] === '0') {
        showT6();
        attempt = 2;
    } else {
        alert('alias niejednoznaczny');
        showAliases();
        attempt = 1;
    }
    loader.style.display = 'none';
    buttonDiv.style.display = '';
}
