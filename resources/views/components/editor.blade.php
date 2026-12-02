<div {{ $attributes->class(['wysio-field', 'wysio-field-invalid' => $hasError()]) }}>
    <textarea name="{{ $name }}" data-wysio data-wysio-options="{{ $optionsJson() }}"@if ($hasError()) aria-invalid="true"@endif>{{ $content }}</textarea>
</div>
@if ($assets['styles'] !== '')
@push($stacks['styles'])
{!! $assets['styles'] !!}
@endpush
@endif
@if ($assets['scripts'] !== '')
@push($stacks['scripts'])
{!! $assets['scripts'] !!}
@endpush
@endif
