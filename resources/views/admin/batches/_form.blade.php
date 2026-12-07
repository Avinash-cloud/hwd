@php
    $isEdit = isset($batch);
    $cloneBatch = $cloneBatch ?? null;
    $source = $batch ?? $cloneBatch;

    $defaultBatchNumber = $isEdit ? $batch->batch_number : ($suggestedBatchNumber ?? '');
    $defaultStatus = $isEdit ? $batch->status : 'ready';
    $defaultGhat = $source?->sourcing_ghat ?? ($defaultGhat ?? 'Sacred Ganga Ghat, Haridwar, Uttarakhand');
    $defaultCollectionDate = $isEdit && $batch->collection_date ? $batch->collection_date->format('Y-m-d') : date('Y-m-d');
    $defaultPackagingDate = $isEdit && $batch->packaging_date ? $batch->packaging_date->format('Y-m-d') : date('Y-m-d');
    $defaultDescription = $source?->description ?? '';
    $defaultPurityNotes = $source?->purity_notes ?? '';
    $defaultVideoUrl = $source?->video_url ?? '';
    $defaultCertPath = $source?->lab_certificate_path ?? '';
    $defaultImagePath = $source?->image ?? '';

    $initialCertSource = old('lab_certificate_path') ? 'url' : ($cloneBatch && $cloneBatch->lab_certificate_path ? 'url' : 'file');

    $resolvePhotoUrl = static function (string $item): string {
        $trimmed = trim($item);
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }
        if (str_starts_with($trimmed, '/')) {
            return asset(ltrim($trimmed, '/'));
        }
        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($trimmed)) {
            return \Illuminate\Support\Facades\Storage::disk('public')->url($trimmed);
        }

        return asset($trimmed);
    };

    $initialPhotoItems = [];
    $oldManifestJson = old('photo_manifest');
    if (is_string($oldManifestJson) && $oldManifestJson !== '') {
        $decodedManifest = json_decode($oldManifestJson, true);
        if (is_array($decodedManifest)) {
            foreach ($decodedManifest as $idx => $entry) {
                if (! is_array($entry)) {
                    continue;
                }
                if (($entry['type'] ?? null) === 'existing' && ! empty($entry['path'])) {
                    $path = (string) $entry['path'];
                    $initialPhotoItems[] = [
                        'id' => 'existing_'.$idx,
                        'kind' => 'existing',
                        'path' => $path,
                        'url' => $resolvePhotoUrl($path),
                        'name' => basename($path),
                    ];
                } elseif (($entry['type'] ?? null) === 'url' && ! empty($entry['value'])) {
                    $url = (string) $entry['value'];
                    $initialPhotoItems[] = [
                        'id' => 'url_'.$idx,
                        'kind' => 'url',
                        'path' => $url,
                        'url' => $resolvePhotoUrl($url),
                        'name' => $url,
                    ];
                }
            }
        }
    } elseif ($source) {
        $sourcePaths = [];
        if (is_string($source->image) && trim($source->image) !== '') {
            $sourcePaths[] = $source->image;
        }
        if (is_array($source->gallery)) {
            foreach ($source->gallery as $item) {
                if (is_string($item) && trim($item) !== '' && ! in_array($item, $sourcePaths, true)) {
                    $sourcePaths[] = $item;
                }
            }
        }
        foreach ($sourcePaths as $idx => $path) {
            $initialPhotoItems[] = [
                'id' => 'existing_'.$idx,
                'kind' => 'existing',
                'path' => $path,
                'url' => $resolvePhotoUrl($path),
                'name' => basename($path),
            ];
        }
    }
@endphp

@if ($errors->any())
    <div class="mb-5 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1.5">
        <div class="font-bold text-rose-900">Please fix the following errors before saving:</div>
        <ul class="list-disc pl-4 space-y-0.5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="space-y-6 text-xs text-slate-700"
     x-data="{
         certSource: '{{ $initialCertSource }}',
         removeCert: {{ old('remove_lab_certificate') ? 'true' : 'false' }},
         _uid: 0,
         photos: @js($initialPhotoItems),
         manifestJson: '[]',
         showUrlInput: false,
         newUrlInput: '',
         dragIndex: null,
         dragOverIndex: null,
         isFileDropOver: false,
         init() {
             this.syncSubmissionInputs();
         },
         addPickedFiles(e) {
             this.appendFiles(e.target.files);
             e.target.value = '';
         },
         appendFiles(fileList) {
             const files = Array.from(fileList || []);
             files.forEach((file) => {
                 if (file && file.type && !file.type.startsWith('image/')) {
                     return;
                 }
                 this.photos.push({
                     id: 'file_' + (++this._uid) + '_' + Date.now(),
                     kind: 'file',
                     file: file,
                     url: URL.createObjectURL(file),
                     name: file.name,
                 });
             });
             this.syncSubmissionInputs();
         },
         addUrlPhoto() {
             const trimmed = this.newUrlInput.trim();
             if (!trimmed) {
                 return;
             }
             this.photos.push({
                 id: 'url_' + (++this._uid) + '_' + Date.now(),
                 kind: 'url',
                 path: trimmed,
                 url: trimmed,
                 name: trimmed,
             });
             this.newUrlInput = '';
             this.showUrlInput = false;
             this.syncSubmissionInputs();
         },
         removePhoto(index) {
             const removed = this.photos[index];
             if (removed && removed.kind === 'file' && removed.url && removed.url.startsWith('blob:')) {
                 URL.revokeObjectURL(removed.url);
             }
             this.photos.splice(index, 1);
             this.syncSubmissionInputs();
         },
         movePhoto(from, to) {
             if (to < 0 || to >= this.photos.length || from === to) {
                 return;
             }
             const [moved] = this.photos.splice(from, 1);
             this.photos.splice(to, 0, moved);
             this.syncSubmissionInputs();
         },
         onDragStart(idx, e) {
             this.dragIndex = idx;
             if (e.dataTransfer) {
                 e.dataTransfer.effectAllowed = 'move';
                 e.dataTransfer.setData('text/plain', String(idx));
             }
         },
         onDropCard(targetIdx) {
             if (this.dragIndex !== null && this.dragIndex !== targetIdx) {
                 this.movePhoto(this.dragIndex, targetIdx);
             }
             this.dragIndex = null;
             this.dragOverIndex = null;
         },
         handleFileDrop(e) {
             this.isFileDropOver = false;
             if (this.dragIndex !== null) {
                 return;
             }
             if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                 this.appendFiles(e.dataTransfer.files);
             }
         },
         syncSubmissionInputs() {
             const dt = new DataTransfer();
             const manifest = [];
             this.photos.forEach((p) => {
                 if (p.kind === 'file' && p.file) {
                     manifest.push({ type: 'file', index: dt.items.length });
                     dt.items.add(p.file);
                 } else if (p.kind === 'existing') {
                     manifest.push({ type: 'existing', path: p.path });
                 } else if (p.kind === 'url') {
                     manifest.push({ type: 'url', value: p.path });
                 }
             });
             this.manifestJson = JSON.stringify(manifest);
             if (this.$refs.submitFilesInput) {
                 this.$refs.submitFilesInput.files = dt.files;
             }
         }
     }">

    <!-- Core Identity & Status -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label for="batch_number" class="block font-medium text-slate-700 mb-1">Batch Code *</label>
            <input type="text"
                   id="batch_number"
                   name="batch_number"
                   value="{{ old('batch_number', $defaultBatchNumber) }}"
                   required
                   placeholder="e.g. NH/HBFB/2026-001"
                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
            <p class="text-[11px] text-slate-400 mt-1">Used directly in public QR verification URLs (<span class="font-mono">/verify/CODE</span>). Supports letters, numbers, <span class="font-mono">-</span>, <span class="font-mono">_</span>, <span class="font-mono">.</span>, and <span class="font-mono">/</span>.</p>
            @error('batch_number')
                <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="status" class="block font-medium text-slate-700 mb-1">Batch Status *</label>
            <select id="status"
                    name="status"
                    required
                    class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600">
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" {{ old('status', $defaultStatus) === $value ? 'selected' : '' }}>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
            <p class="text-[11px] text-slate-400 mt-1">The newest <strong class="text-slate-600">Ready</strong> batch by collection date is auto-assigned to new orders.</p>
            @error('status')
                <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <!-- Sourcing Ghat -->
    <div>
        <label for="sourcing_ghat" class="block font-medium text-slate-700 mb-1">Holy Sourcing Ghat *</label>
        <input type="text"
               id="sourcing_ghat"
               name="sourcing_ghat"
               list="sourcing-ghat-presets"
               value="{{ old('sourcing_ghat', $defaultGhat) }}"
               required
               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
        <datalist id="sourcing-ghat-presets">
            <option value="Sacred Ganga Ghat, Haridwar, Uttarakhand">
            <option value="Brahmakund, Har Ki Pauri, Haridwar, Uttarakhand">
            <option value="Har Ki Pauri, Haridwar, Uttarakhand">
            <option value="Subhash Ghat, Haridwar, Uttarakhand">
            <option value="Kankhal Daksh Prajapati Ghat, Haridwar, Uttarakhand">
        </datalist>
        @error('sourcing_ghat')
            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
        @enderror
    </div>

    <!-- Collection & Packaging Dates -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label for="collection_date" class="block font-medium text-slate-700 mb-1">Water Collection Date *</label>
            <input type="date"
                   id="collection_date"
                   name="collection_date"
                   value="{{ old('collection_date', $defaultCollectionDate) }}"
                   required
                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
            @error('collection_date')
                <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="packaging_date" class="block font-medium text-slate-700 mb-1">Packaging / Seal Date *</label>
            <input type="date"
                   id="packaging_date"
                   name="packaging_date"
                   value="{{ old('packaging_date', $defaultPackagingDate) }}"
                   required
                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
            @error('packaging_date')
                <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <!-- Ceremony Description & Purity Notes -->
    <div>
        <label for="description" class="block font-medium text-slate-700 mb-1">Ganga Aarti & Ceremony Description</label>
        <textarea id="description"
                  name="description"
                  rows="3"
                  class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600"
                  placeholder="Brahma Muhurta morning Aarti sacred collection at Haridwar...">{{ old('description', $defaultDescription) }}</textarea>
        @error('description')
            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="purity_notes" class="block font-medium text-slate-700 mb-1">Lab Testing & Purity Assay Notes</label>
        <textarea id="purity_notes"
                  name="purity_notes"
                  rows="3"
                  class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600"
                  placeholder="pH 7.8, Zero Coliform, High Dissolved Oxygen, 100% natural Himalayan minerals...">{{ old('purity_notes', $defaultPurityNotes) }}</textarea>
        @error('purity_notes')
            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
        @enderror
    </div>

    <!-- Lab Certificate Upload / Path -->
    <div class="pt-5 border-t border-slate-100 space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <span class="block font-semibold text-slate-800">Lab Purity Certificate (PDF or Image)</span>
                <span class="block text-[11px] text-slate-500">Upload a lab report file or link an existing certificate path/URL.</span>
            </div>
            <div class="flex rounded-md bg-slate-100 p-0.5 text-xs w-fit">
                <button type="button"
                        @click="certSource = 'file'"
                        :class="certSource === 'file' ? 'bg-white text-slate-900 shadow-xs font-medium' : 'text-slate-600'"
                        class="px-2.5 py-1 rounded transition">
                    Upload File
                </button>
                <button type="button"
                        @click="certSource = 'url'"
                        :class="certSource === 'url' ? 'bg-white text-slate-900 shadow-xs font-medium' : 'text-slate-600'"
                        class="px-2.5 py-1 rounded transition">
                    Path / URL
                </button>
            </div>
        </div>

        <div x-show="certSource === 'file'">
            <input type="file"
                   name="lab_certificate_file"
                   accept=".pdf,image/*"
                   @change="removeCert = false"
                   class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border file:border-slate-300 file:text-xs file:font-medium file:bg-white file:text-slate-700 hover:file:bg-slate-50 file:cursor-pointer" />
            <p class="text-[11px] text-slate-400 mt-1">Supported: PDF, JPG, PNG, WEBP up to 10 MB.</p>
            @error('lab_certificate_file')
                <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div x-show="certSource === 'url'" x-cloak>
            <input type="text"
                   name="lab_certificate_path"
                   value="{{ old('lab_certificate_path', $defaultCertPath) }}"
                   :disabled="certSource !== 'url'"
                   placeholder="/certificates/hb-cert-2026-001.pdf or https://..."
                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 font-mono placeholder-slate-400 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
            @error('lab_certificate_path')
                <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        @if ($source && $source->lab_certificate_path)
            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="px-2 py-0.5 rounded bg-sky-100 text-sky-800 font-semibold text-[10px] uppercase shrink-0">Attached</span>
                    <a href="{{ $source->lab_certificate_url }}" target="_blank" class="font-mono text-[11px] text-amber-700 hover:underline truncate">
                        {{ $source->lab_certificate_path }} ↗
                    </a>
                </div>
                @if ($isEdit)
                    <label class="flex items-center gap-1.5 text-[11px] text-rose-700 font-medium cursor-pointer">
                        <input type="checkbox"
                               name="remove_lab_certificate"
                               value="1"
                               x-model="removeCert"
                               class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                        <span>Remove certificate</span>
                    </label>
                @endif
            </div>
        @endif
    </div>

    <!-- Batch Ghat / Collection Photos (Unified One-by-One & Drag-to-Reorder) -->
    <div class="pt-5 border-t border-slate-100 space-y-3"
         @dragover.prevent="if (dragIndex === null) isFileDropOver = true"
         @dragleave.self="isFileDropOver = false"
         @drop.prevent="handleFileDrop($event)">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <span class="block font-semibold text-slate-800">Ghat Collection Photos</span>
                <span class="block text-[11px] text-slate-500">Add photos one by one or together. Drag cards to change position — the <strong>1st photo</strong> is used as the primary preview.</span>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <button type="button"
                        @click="$refs.photoPicker.click()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-300 font-semibold text-xs transition">
                    <span>+ Add Photo</span>
                </button>
                <button type="button"
                        @click="showUrlInput = !showUrlInput"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-medium text-xs transition">
                    <span>+ Add URL</span>
                </button>
            </div>
        </div>

        <input type="file"
               x-ref="photoPicker"
               multiple
               accept="image/*"
               @change="addPickedFiles($event)"
               class="hidden" />
        <input type="file"
               name="photo_files[]"
               x-ref="submitFilesInput"
               multiple
               class="hidden" />
        <input type="hidden" name="photo_manifest" :value="manifestJson" />
        @if (! $isEdit && $cloneBatch)
            <input type="hidden" name="clone_source_id" value="{{ $cloneBatch->id }}" />
        @endif

        <!-- Optional Inline Add-by-URL Input -->
        <div x-show="showUrlInput" x-cloak class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 p-3 rounded-xl bg-slate-50 border border-slate-200">
            <input type="text"
                   x-model="newUrlInput"
                   @keydown.enter.prevent="addUrlPhoto()"
                   placeholder="Paste image path or URL (e.g. /images/ganga-holy-waters.jpg or https://...)"
                   class="flex-1 px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs font-mono text-slate-800 placeholder-slate-400 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
            <div class="flex items-center gap-2">
                <button type="button"
                        @click="addUrlPhoto()"
                        class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-medium transition">
                    Add
                </button>
                <button type="button"
                        @click="showUrlInput = false; newUrlInput = ''"
                        class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-600 text-xs transition">
                    Cancel
                </button>
            </div>
        </div>

        <!-- Empty Dropzone State -->
        <div x-show="photos.length === 0"
             @click="$refs.photoPicker.click()"
             :class="isFileDropOver ? 'border-amber-500 bg-amber-50/50' : 'border-slate-300 hover:border-amber-500 hover:bg-amber-50/20'"
             class="border-2 border-dashed rounded-xl p-6 text-center cursor-pointer transition space-y-1.5">
            <div class="text-slate-700 font-semibold">Click to add ghat photo(s) or drop image files here</div>
            <p class="text-[11px] text-slate-400">Supported: JPG, PNG, WEBP, GIF up to 5 MB each. You can add more photos one by one after selecting the first.</p>
        </div>

        <!-- Draggable Photo Grid -->
        <div x-show="photos.length > 0" x-cloak class="space-y-2.5">
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                <template x-for="(photo, idx) in photos" :key="photo.id">
                    <div draggable="true"
                         @dragstart="onDragStart(idx, $event)"
                         @dragover.prevent="if (dragIndex !== null && dragIndex !== idx) dragOverIndex = idx"
                         @dragenter.prevent="if (dragIndex !== null && dragIndex !== idx) dragOverIndex = idx"
                         @dragleave="if (dragOverIndex === idx) dragOverIndex = null"
                         @drop.prevent="onDropCard(idx)"
                         @dragend="dragIndex = null; dragOverIndex = null"
                         :class="{
                             'opacity-50 scale-95': dragIndex === idx,
                             'ring-2 ring-amber-500 border-amber-500 bg-amber-50/30': dragOverIndex === idx,
                             'border-amber-400 ring-1 ring-amber-300/70': idx === 0 && dragOverIndex !== idx,
                             'border-slate-200': idx !== 0 && dragOverIndex !== idx
                         }"
                         class="border rounded-xl p-1.5 bg-white shadow-2xs space-y-1.5 cursor-grab active:cursor-grabbing transition select-none">
                        <div class="w-full h-24 rounded-lg overflow-hidden bg-slate-100 relative">
                            <img :src="photo.url" :alt="photo.name || 'Batch photo'" class="w-full h-full object-cover pointer-events-none">
                            <span x-show="idx === 0"
                                  class="absolute top-1.5 left-1.5 px-1.5 py-0.5 rounded bg-amber-600 text-white text-[9px] font-bold shadow-xs">
                                ★ Preview
                            </span>
                            <span x-show="idx > 0"
                                  class="absolute top-1.5 left-1.5 px-1.5 py-0.5 rounded bg-slate-900/80 text-white text-[9px] font-bold"
                                  x-text="'#' + (idx + 1)"></span>
                            <button type="button"
                                    @click.stop="removePhoto(idx)"
                                    title="Remove photo"
                                    class="absolute top-1.5 right-1.5 w-5 h-5 rounded-full bg-slate-900/75 hover:bg-rose-600 text-white text-[10px] font-bold flex items-center justify-center transition">
                                ✕
                            </button>
                        </div>
                        <div class="flex items-center justify-between px-1 text-[10px] text-slate-500">
                            <span class="font-medium text-slate-400">⋮⋮ Drag</span>
                            <div class="flex items-center gap-0.5">
                                <button type="button" @click="movePhoto(idx, idx - 1)" :disabled="idx === 0" title="Move Left" class="p-0.5 rounded hover:bg-slate-100 disabled:opacity-25">◀</button>
                                <button type="button" @click="movePhoto(idx, idx + 1)" :disabled="idx === photos.length - 1" title="Move Right" class="p-0.5 rounded hover:bg-slate-100 disabled:opacity-25">▶</button>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Add Another Photo Tile -->
                <button type="button"
                        @click="$refs.photoPicker.click()"
                        class="border-2 border-dashed border-slate-300 hover:border-amber-500 hover:bg-amber-50/30 rounded-xl min-h-[124px] flex flex-col items-center justify-center gap-1 text-slate-500 hover:text-amber-800 transition p-2">
                    <span class="text-lg font-bold leading-none">+</span>
                    <span class="text-[11px] font-medium">Add Photo</span>
                </button>
            </div>
            <p class="text-[11px] text-slate-400">Tip: Drag any photo to the first slot (<span class="font-semibold text-amber-700">★ Preview</span>) to set it as the main batch thumbnail.</p>
        </div>

        @error('photo_files')
            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
        @enderror
        @error('photo_files.*')
            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
        @enderror
        @error('image_file')
            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
        @enderror
        @error('image_url')
            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
        @enderror
        @error('gallery_files.*')
            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
        @enderror
    </div>

    <!-- Aarti Collection Video URL -->
    <div class="pt-5 border-t border-slate-100">
        <label for="video_url" class="block font-medium text-slate-700 mb-1">Aarti Collection Video URL</label>
        <input type="url"
               id="video_url"
               name="video_url"
               value="{{ old('video_url', $defaultVideoUrl) }}"
               placeholder="https://www.youtube.com/watch?v=..."
               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
        @error('video_url')
            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
        @enderror
    </div>
</div>
