@extends('layouts.app')

@section('title', $document['titre'].' | OEV')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/documentation.css') }}">
@endpush

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi {{ $document['icone'] }}" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1"><a href="{{ route('documentation.index') }}" class="text-decoration-none">Documentation</a></p>
        <h1 class="h3 mb-1">{{ $document['titre'] }}</h1>
        <p class="text-muted mb-0">{{ $document['resume'] }}</p>
      </div>
    </div>
    @if ($pdfDisponible)
      <div class="document-actions">
        <a class="btn btn-primary" href="{{ route('documentation.pdf', $cle) }}">
          <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i> Télécharger en PDF
        </a>
      </div>
    @endif
  </div>

  {{-- Contenu : docs/interne/, converti par App\Support\DocumentMarkdown (HTML brut retiré). --}}
  <article class="panel document-interne">
    {!! $contenu !!}
  </article>
</div>
@endsection
