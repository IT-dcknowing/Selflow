{{-- Télécharger la pièce en image (02/12/2026, propriétaire) : une capture PNG
     de ce qui est affiché, pour l'envoyer par messagerie. Le PDF reste le
     document de référence ; l'image n'en est qu'une vue. La bibliothèque ne se
     charge qu'au premier clic. --}}
<script>
function telechargerEnImage(cible, nomFichier, bouton) {
    const zone = typeof cible === 'string' ? document.querySelector(cible) : cible;
    if (!zone) return;
    const texte = bouton ? bouton.innerHTML : null;
    if (bouton) { bouton.disabled = true; bouton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Image…'; }
    const fin = () => { if (bouton) { bouton.disabled = false; bouton.innerHTML = texte; } };
    const capturer = () => window.html2canvas(zone, {
        scale: 2, useCORS: true, logging: false, backgroundColor: '#ffffff',
        ignoreElements: el => el.classList && (el.classList.contains('no-print') || el.classList.contains('no-print-bar')),
    }).then(canvas => {
        const lien = document.createElement('a');
        lien.download = (nomFichier || 'piece').replace(/[^\w.\-]+/g, '_') + '.png';
        lien.href = canvas.toDataURL('image/png');
        document.body.appendChild(lien);
        lien.click();
        lien.remove();
    }).catch(() => {
        if (bouton) bouton.title = "L'image n'a pas pu être produite : utilisez le PDF.";
    }).finally(fin);

    if (window.html2canvas) { capturer(); return; }
    const s = document.createElement('script');
    s.src = '{{ asset('vendor/html2canvas/html2canvas.min.js') }}';
    s.onload = capturer;
    s.onerror = fin;
    document.head.appendChild(s);
}
</script>
