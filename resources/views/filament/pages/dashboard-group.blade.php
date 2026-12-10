<div class="zz-desk-group">
    <div class="zz-desk-group-head">
        <span class="zz-desk-group-title">{{ $title }}</span>
        @if (filled($note ?? null))
            <span class="zz-desk-group-note">{{ $note }}</span>
        @endif
    </div>
    <i class="zz-desk-rule" aria-hidden="true"></i>
</div>
