@php
    $existingPhotos = isset($photos) ? $photos : collect();
@endphp

@push('styles')
<style>
    .gallery-editor {
        background: rgba(255, 255, 255, .03);
        border: 1px solid var(--border-subtle, rgba(255, 255, 255, .10));
        border-radius: 10px;
        padding: 10px 12px;
    }
    .gallery-editor-head {
        font-size: 12px;
        font-weight: 600;
        color: var(--theme-text-color, #E4F5EC);
        opacity: .85;
        margin-bottom: 8px;
    }
    .gallery-editor-head small { opacity: .7; font-weight: 400; }
    .gallery-sortable {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        min-height: 24px;
    }
    .gallery-tile {
        position: relative;
        width: 150px;
        border-radius: 8px;
        overflow: hidden;
        border: 1px solid var(--border-subtle, rgba(255, 255, 255, .10));
        background: var(--bg-surface-alt, #121212);
        display: flex;
        flex-direction: column;
    }
    .gallery-tile img {
        width: 100%;
        height: 110px;
        object-fit: cover;
        display: block;
        pointer-events: none;
    }
    .gallery-tile-alt {
        width: 100%;
        border: 0;
        border-top: 1px solid var(--border-subtle, rgba(255, 255, 255, .10));
        background: #fff;
        color: #111;
        font-size: 11px;
        line-height: 1.3;
        padding: 5px 7px;
        outline: none;
    }
    .gallery-tile-alt:focus {
        box-shadow: inset 0 0 0 1px var(--accent, #04A871);
    }
    .gallery-tile.is-dragging {
        opacity: .5;
        outline: 2px dashed var(--accent, #04A871);
        outline-offset: 1px;
    }
    .gallery-handle {
        position: absolute;
        left: 4px;
        top: 4px;
        width: 22px;
        height: 22px;
        border-radius: 4px;
        background: rgba(0, 0, 0, .6);
        color: #fff;
        font-size: 13px;
        line-height: 22px;
        text-align: center;
        cursor: grab;
        z-index: 3;
        touch-action: none;
        user-select: none;
    }
    .gallery-handle:active { cursor: grabbing; }
    .gallery-remove {
        position: absolute;
        right: 4px;
        top: 4px;
        width: 22px;
        height: 22px;
        padding: 0;
        border: 0;
        border-radius: 50%;
        background: rgba(220, 53, 69, .92);
        color: #fff;
        font-size: 15px;
        line-height: 1;
        cursor: pointer;
        z-index: 3;
    }
    .gallery-remove:hover { background: #dc3545; }
    .gallery-tile-badge {
        position: absolute;
        left: 4px;
        bottom: 4px;
        font-size: 10px;
        padding: 1px 6px;
        border-radius: 9px;
        background: rgba(2, 123, 80, .9);
        color: #fff;
        z-index: 2;
    }
</style>
@endpush

<div class="col-lg-6 mb-4 position-relative">
    {{ html()->label('Product Gallery (Multiple Images - 800px X 800px recommended)', 'gallery') }}
    <input type="file" name="gallery[]" id="galleryInput" class="form-control" multiple accept="image/*">
    <div class="form-text">
        Drag the tiles to set the storefront order. × removes an image.
    </div>
    @error('gallery')
        <p class="validation-message">{{ $message }}</p>
    @enderror
</div>

<div class="col-12 mb-4">
    <div class="gallery-editor">
        <div class="gallery-editor-head">
            Product images <small>— drag to reorder, × to delete, add alt text below each image. Newly picked files join the same list.</small>
        </div>
        <div class="gallery-sortable" id="galleryItems">
            @foreach($existingPhotos as $photo)
                <div class="gallery-tile" data-gallery-item data-photo-id="{{ $photo->id }}">
                    <span class="gallery-handle" data-gallery-drag title="Drag to reorder">⠿</span>
                    <img src="{{ asset('storage/' . $photo->photo_path) }}" alt="{{ $photo->alt_text ?? 'Gallery image' }}">
                    <input type="text" name="gallery_alts[{{ $photo->id }}]" value="{{ $photo->alt_text }}" class="gallery-tile-alt" placeholder="Alt text" aria-label="Image alt text">
                    <input type="hidden" name="gallery_order[]" value="photo:{{ $photo->id }}">
                    <button type="button" class="gallery-remove" data-remove-photo title="Delete this image">&times;</button>
                </div>
            @endforeach
        </div>
        <div id="galleryDeleted"></div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var input = document.getElementById('galleryInput');
    var grid = document.getElementById('galleryItems');
    if (!input || !input.form || !grid) return;

    // Tells the server the tile list is JS-managed: only the listed photos and
    // listed uploads are kept, everything else is treated as removed.
    var managed = document.createElement('input');
    managed.type = 'hidden';
    managed.name = 'gallery_managed';
    managed.value = '1';
    input.form.appendChild(managed);

    var deletedHolder = document.getElementById('galleryDeleted');
    var picked = [];   // [{ file, index, url }]

    // ── Drag sorting (pointer events: mouse + touch) ─────────────────────
    var dragging = null;

    grid.addEventListener('pointerdown', function (event) {
        var handle = event.target.closest('[data-gallery-drag]');
        if (!handle) return;

        var item = handle.closest('[data-gallery-item]');
        if (!item) return;

        event.preventDefault();
        dragging = item;
        item.classList.add('is-dragging');
    });

    document.addEventListener('pointermove', function (event) {
        if (!dragging) return;

        var under = document.elementFromPoint(event.clientX, event.clientY);
        var over = under ? under.closest('[data-gallery-item]') : null;

        if (!over || over === dragging || over.parentNode !== grid) return;

        var rect = over.getBoundingClientRect();
        var before = (event.clientX - rect.left) < (rect.width / 2);
        grid.insertBefore(dragging, before ? over : over.nextSibling);
    }, { passive: true });

    ['pointerup', 'pointercancel'].forEach(function (name) {
        document.addEventListener(name, function () {
            if (!dragging) return;
            dragging.classList.remove('is-dragging');
            dragging = null;
        });
    });

    // ── Delete any tile (saved image or pending upload) ──────────────────
    grid.addEventListener('click', function (event) {
        var button = event.target.closest('[data-remove-photo]');
        if (!button) return;

        var tile = button.closest('[data-gallery-item]');
        if (!tile) return;

        var photoId = tile.getAttribute('data-photo-id');
        var fileIndex = tile.getAttribute('data-file-index');

        if (photoId) {
            var hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'delete_photos[]';
            hidden.value = photoId;
            deletedHolder.appendChild(hidden);
        }

        if (fileIndex !== null) {
            picked = picked.filter(function (entry) { return String(entry.index) !== fileIndex; });
        }

        tile.remove();
    });

    // ── Newly picked files join the same grid, at the end ────────────────
    function tileForFile(entry) {
        var tile = document.createElement('div');
        tile.className = 'gallery-tile';
        tile.setAttribute('data-gallery-item', '');
        tile.setAttribute('data-file-index', String(entry.index));

        var handle = document.createElement('span');
        handle.className = 'gallery-handle';
        handle.setAttribute('data-gallery-drag', '');
        handle.title = 'Drag to reorder';
        handle.textContent = '⠿';

        var img = document.createElement('img');
        img.alt = '';
        img.src = entry.url;

        var altInput = document.createElement('input');
        altInput.type = 'text';
        altInput.name = 'gallery_new_alts[' + entry.index + ']';
        altInput.className = 'gallery-tile-alt';
        altInput.placeholder = 'Alt text';
        altInput.setAttribute('aria-label', 'Image alt text');

        var badge = document.createElement('span');
        badge.className = 'gallery-tile-badge';
        badge.textContent = 'New';

        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'gallery-remove';
        remove.setAttribute('data-remove-photo', '');
        remove.title = 'Remove from upload';
        remove.innerHTML = '&times;';

        var order = document.createElement('input');
        order.type = 'hidden';
        order.name = 'gallery_order[]';
        order.value = 'new:' + entry.index;

        tile.appendChild(handle);
        tile.appendChild(img);
        tile.appendChild(altInput);
        tile.appendChild(badge);
        tile.appendChild(remove);
        tile.appendChild(order);

        return tile;
    }

    input.addEventListener('change', function () {
        // Drop the previous pending previews (files were re-picked).
        grid.querySelectorAll('[data-file-index]').forEach(function (tile) { tile.remove(); });

        picked = Array.prototype.map.call(input.files, function (file, index) {
            return { file: file, index: index, url: URL.createObjectURL(file) };
        });

        picked.forEach(function (entry) {
            grid.appendChild(tileForFile(entry));
        });
    });
})();
</script>
@endpush
