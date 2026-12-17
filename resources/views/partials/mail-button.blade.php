{{-- Drop-in "Email" button.  Opens the composer when the plan has the Integrations module, otherwise falls back to a plain mailto: link.

     @include('partials.mail-button', ['to' => $lead->email, 'lead' => $lead->id, 'subject' => 'Your enquiry'])

     Optional: label, icon, class, subject, body, cc, bcc, lead, contact, company, deal --}}
@php
    $mbTo    = $to ?? '';
    $mbClass = $class ?? 'btn btn-sm btn-outline-primary';
    $mbIcon  = $icon ?? 'bi-envelope';
    $mbLabel = $label ?? 'Email';
@endphp
@if ($mbTo && \App\Support\Modules::enabled(\App\Support\Modules::INTEGRATIONS))
    <button type="button" class="{{ $mbClass }}"
        data-lf-mail="{{ $mbTo }}"
        @isset($subject) data-lf-subject="{{ $subject }}" @endisset
        @isset($body) data-lf-body="{{ $body }}" @endisset
        @isset($cc) data-lf-cc="{{ $cc }}" @endisset
        @isset($bcc) data-lf-bcc="{{ $bcc }}" @endisset
        @isset($lead) data-lf-lead="{{ $lead }}" @endisset
        @isset($contact) data-lf-contact="{{ $contact }}" @endisset
        @isset($company) data-lf-company="{{ $company }}" @endisset
        @isset($deal) data-lf-deal="{{ $deal }}" @endisset
    ><i class="bi {{ $mbIcon }}"></i>@if ($mbLabel !== '') <span>{{ $mbLabel }}</span>@endif</button>
@elseif ($mbTo)
    <a class="{{ $mbClass }}" href="mailto:{{ $mbTo }}"><i class="bi {{ $mbIcon }}"></i>@if ($mbLabel !== '') <span>{{ $mbLabel }}</span>@endif</a>
@endif