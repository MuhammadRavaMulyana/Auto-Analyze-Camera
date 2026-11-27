@props(['num', 'title', 'id' => null])
<div class="sec-head" @if($id) id="{{ $id }}" @endif>
    <span class="sec-num">{{ $num }}</span>
    <h2 class="sec-title">{{ $title }}</h2>
    <span class="sec-line"></span>
    @isset($actions)<div class="sec-actions">{{ $actions }}</div>@endisset
</div>
