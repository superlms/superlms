@props(['initialValue' => ''])

{{-- The editor's own files, here where it is used: every page of the panels used to load them. --}}
@once
    <link rel="stylesheet" type="text/css" href="https://unpkg.com/trix@2.0.8/dist/trix.css">
    <script type="text/javascript" src="https://unpkg.com/trix@2.0.8/dist/trix.umd.min.js"></script>
@endonce

<div wire:ignore {{ $attributes }} x-data @trix-blur = "$dispatch('change',$event.target.value)">
    <input id="x" value="{{$initialValue}}" type="hidden">
    <trix-editor input = "x" class="form-textarea block w-full transition duration-150 ease-in-out sm:text-sm sm:leading-5">

    </trix-editor>
</div>
