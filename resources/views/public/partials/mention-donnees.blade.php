{{-- Mention d'information (loi n° 037-2026/ALP) sous chaque formulaire public. Paramètre : $finalite. --}}
<p class="mention-donnees small text-muted mt-3 mb-0">
  <i class="bi bi-shield-lock me-1"></i>
  Les informations saisies sont traitées par le Ministère de la Famille et de la Solidarité pour {{ $finalite }}.
  Elles ne sont accessibles qu'aux agents habilités du programme OEV.
  Vous disposez d'un droit d'accès, de rectification et d'opposition :
  <a href="{{ route('public.confidentialite') }}">politique de confidentialité et de protection des données personnelles</a>.
</p>
