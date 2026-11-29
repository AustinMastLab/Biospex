@if (null !== $notices)
    {{-- Dismissed in the browser only (Alpine); it shows again on the next page. --}}
    <div class="alert alert-warning alert-dismissible text-center" style="margin-bottom: 0;" role="alert"
         x-data="{ open: true }" x-show="open">
        <button type="button" class="close" @click="open = false" aria-label="{{ t('Dismiss') }}"><span aria-hidden="true">&times;</span></button>
        @foreach ($notices as $notice)
            <p><strong>{{ t('Warning') }}: </strong> {!! $notice->message !!}</p>
        @endforeach
    </div>
@endif