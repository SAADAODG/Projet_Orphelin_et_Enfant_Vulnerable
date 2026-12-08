{{--
  Notifications SweetAlert de toutes les pages (inclus par chaque layout, avant @stack('scripts')).

  Messages affichés :
    session('error' | 'warning' | 'success' | 'info' | 'status')
    erreurs de validation du sac par défaut ($errors), avec la note facultative $noteErreursFormulaire
    définie par la page (ex. rappel de sélectionner à nouveau les fichiers).
  Les erreurs passent avant les succès, pour ne jamais être masquées.
--}}
@php
  $alertesFlash = [];
  $erreursValidation = isset($errors) ? $errors->getBag('default') : null;
  // Formulaire envoyé depuis une fenêtre (champ _modale ajouté par main.js) : la fenêtre se rouvre avec la saisie et
  // chaque champ en erreur signalé ; pas de notification en plus
  $modaleARouvrir = old('_modale');

  if ($erreursValidation && $erreursValidation->any() && ! $modaleARouvrir) {
    $alertesFlash[] = ['type' => 'validation', 'messages' => $erreursValidation->all(), 'note' => $noteErreursFormulaire ?? null];
  }
  foreach (['error' => 'error', 'warning' => 'warning', 'success' => 'success', 'info' => 'info', 'status' => 'info'] as $cle => $type) {
    if (is_string($message = session($cle)) && $message !== '') {
      $alertesFlash[] = ['type' => $type, 'message' => $message];
    }
  }
  // Fenêtre à rouvrir (voir main.js, initModalesErreurs) : saisie renvoyée sans mot de passe
  $erreursFormulaire = $modaleARouvrir && $erreursValidation && $erreursValidation->any() ? [
      'modale' => $modaleARouvrir,
      'declencheur' => old('_modale_declencheur'),
      'erreurs' => $erreursValidation->toArray(),
      'anciens' => collect(session()->getOldInput())->except(['_token', '_method', '_modale', '_modale_declencheur', 'password', 'password_confirmation', 'current_password'])->all(),
  ] : null;
@endphp
<link rel="stylesheet" href="{{ asset('assets/vendors/sweetalert2/sweetalert2.min.css') }}">
<script src="{{ asset('assets/vendors/sweetalert2/sweetalert2.min.js') }}"></script>
<script src="{{ asset('assets/js/alertes.js') }}"></script>
<script type="application/json" id="alertes-flash">@json($alertesFlash)</script>
@if ($erreursFormulaire)
  <script type="application/json" id="erreurs-formulaire">@json($erreursFormulaire)</script>
@endif
