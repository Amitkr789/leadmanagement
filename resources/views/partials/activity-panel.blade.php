{{-- @include('partials.activity-panel', ['type' => 'lead|contact|company|deal', 'id' => $record->id])
     Renders the notes + follow-ups of that record (and, by default, its related records). Needs partials.activity-assets in the layout. --}}
<div data-lf-activity data-subject-type="{{ $type }}" data-subject-id="{{ $id }}"></div>