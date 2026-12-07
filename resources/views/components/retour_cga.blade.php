{{-- Bouton « Retour à CGA Connect » : seulement pour ceux arrivés par le lien CGA. --}}
@if($url)
<a href="{{ $url }}" id="retour-cga-connect"
   style="position:fixed;left:18px;bottom:18px;z-index:99999;display:inline-flex;align-items:center;gap:8px;
          padding:10px 16px;border-radius:999px;background:#0f172a;color:#fff;font:600 13px/1 system-ui,sans-serif;
          text-decoration:none;box-shadow:0 8px 24px rgba(15,23,42,.3);">
    <span style="font-size:15px;">&#8592;</span> Retour à CGA Connect
</a>
@endif
