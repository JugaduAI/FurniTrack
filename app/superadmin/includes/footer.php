</main>

    <footer style="
        padding:20px 30px;
        text-align:center;
        border-top:1px solid #25302e;
        color:#78817e;
        font-size:12px;
    ">
        Powered by FurniTrack
    </footer>

</div>

<div id="sidebarOverlay" style="
    display:none;
    position:fixed;
    inset:0;
    background:rgba(0,0,0,.55);
    z-index:900;
"></div>

<script>
const sidebar = document.getElementById("superSidebar");
const toggle = document.getElementById("sidebarToggle");
const overlay = document.getElementById("sidebarOverlay");

if (toggle && sidebar && overlay) {

    toggle.addEventListener("click", function () {
        sidebar.classList.toggle("open");

        overlay.style.display =
            sidebar.classList.contains("open") ? "block" : "none";
    });

    overlay.addEventListener("click", function () {
        sidebar.classList.remove("open");
        overlay.style.display = "none";
    });

}
</script>

</body>
</html>
