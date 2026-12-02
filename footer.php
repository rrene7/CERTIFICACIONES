<?php // footer.php ?>
</main>
<footer class="text-center text-white mt-5 w-100" style="background-color:#003366;">
    <div class="container p-4">
        <h6 class="fw-bold">2025 – Año de la Alfabetización</h6>
        <p class="mb-3">Policía Nacional de Panamá</p>
        <section class="mb-3">
            <a class="btn btn-outline-light btn-floating m-1" href="https://www.facebook.com/PNPma/" target="_blank"><i class="fab fa-facebook-f"></i></a>
            <a class="btn btn-outline-light btn-floating m-1" href="https://www.instagram.com/policiadepanama/" target="_blank"><i class="fab fa-instagram"></i></a>
            <a class="btn btn-outline-light btn-floating m-1" href="https://twitter.com/policiadepanama" target="_blank"><i class="fab fa-twitter"></i></a>
            <a class="btn btn-outline-light btn-floating m-1" href="https://www.youtube.com/@PoliciaNacionaldePanama" target="_blank"><i class="fab fa-youtube"></i></a>
            <a class="btn btn-outline-light btn-floating m-1" href="https://www.tiktok.com/@policiadepanama" target="_blank"><i class="fab fa-tiktok"></i></a>
        </section>
        <p>
            <a href="https://www.policia.gob.pa/" class="text-white text-decoration-none fw-bold" target="_blank">www.policia.gob.pa</a>
        </p>
    </div>
    <div class="text-center p-3" style="background-color: rgba(0,0,0,0.2);">
        &copy; <?php echo date("Y"); ?> | Policía Nacional de Panamá — Todos los derechos reservados
    </div>
</footer>
<?php if(empty($certSensitivePage)):?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php else:?>
<script>
(function(){
 const toggle=document.querySelector('.navbar-toggler'),nav=document.getElementById('topNav');
 if(toggle&&nav)toggle.addEventListener('click',()=>toggle.setAttribute('aria-expanded',String(nav.classList.toggle('show'))));
 const dropdown=document.getElementById('configDropdown'),menu=dropdown&&dropdown.nextElementSibling;
 if(dropdown&&menu){
 dropdown.addEventListener('click',e=>{e.preventDefault();dropdown.setAttribute('aria-expanded',String(menu.classList.toggle('show')));});
 document.addEventListener('click',e=>{if(!dropdown.contains(e.target)&&!menu.contains(e.target)){menu.classList.remove('show');dropdown.setAttribute('aria-expanded','false');}});
 }
})();
</script>
<?php endif;?>
<a id="btn-float-inicio" href="/rendicion_cuentas/login.php" class="btn btn-primary rounded-circle d-md-none d-print-none" title="Inicio" style="position:fixed;bottom:16px;right:16px;width:56px;height:56px;display:flex;align-items:center;justify-content:center;box-shadow:0 2px 8px rgba(0,0,0,.3);z-index:1080;"><i class="fa-solid fa-house"></i></a>
</body>
</html>