// Hides the bank list while a BLIK code is typed. The list is hidden, not re-rendered,
// so click handlers attached to the bank tiles keep working.
(function () {
    var code = document.getElementById("blikcode");
    if (!code) {
        return;
    }
    code.onkeyup = function () {
        var groups = document.getElementById("groups_v");
        if (groups) {
            groups.style.display = code.value !== "" ? "none" : "";
        }
    };
})();
