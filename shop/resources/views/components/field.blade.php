@props(['name', 'label', 'hint' => null, 'optional' => false])
<label>{{ $label }}@if ($optional)<span class="hint">Optional</span>@endif
<input name="{{ $name }}" value="{{ old($name) }}" @required(! $optional) @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror {{ $attributes }}>
@if ($hint)<span class="hint" id="{{ $name }}-hint">{{ $hint }}</span>@endif
@error($name)<span class="error" id="{{ $name }}-error">{{ $message }}</span>@enderror</label>
