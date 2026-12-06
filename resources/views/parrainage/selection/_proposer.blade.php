{{--
  Bouton « Proposer la liste selon les quotas » : retient, région par région, les OEV éligibles les plus urgents
  dans la limite du quota restant. Variables : $session, $deja (des OEV sont déjà retenus : la liste est complétée)
--}}
<form method="POST" action="{{ route('parrainage.sessions.selection.proposer', $session) }}"
      data-confirm="{{ $deja ? 'Compléter la liste avec les OEV les plus urgents de chaque région, dans la limite du reste de son quota ?' : 'Retenir, pour chaque région, les OEV les plus urgents dans la limite de son quota ? Vous pourrez ensuite retirer ou ajouter des OEV avant de valider la liste.' }}">
  @csrf
  <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-magic" aria-hidden="true"></i> {{ $deja ? 'Compléter selon les quotas' : 'Proposer la liste selon les quotas' }}</button>
</form>
