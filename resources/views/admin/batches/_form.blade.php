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

    $resolvedImagePreview = old('image_url', $source?->image_url ?? '');
    $initialCertSource = old('lab_certificate_path') ? 'url' : ($cloneBatch && $cloneBatch->lab_certificate_path ? 'url' : 'file');
    $initialImageSource = old('image_url') ? 'url' : ($cloneBatch && $cloneBatch->image ? 'url' : 'file');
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
         imageSource: '{{ $initialImageSource }}',
         certSource: '{{ $initialCertSource }}',
         previewUrl: @js($resolvedImagePreview),
         removeImage: {{ old('remove_image') ? 'true' : 'false' }},
         removeCert: {{ old('remove_lab_certificate') ? 'true' : 'false' }},
         handleImageSelect(e) {
             const file = e.target.files[0];
             if (file) {
                 this.previewUrl = URL.createObjectURL(file);
                 this.removeImage = false;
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
                   placeholder="e.g. HB-GANG-2026-001"
                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
            <p class="text-[11px] text-slate-400 mt-1">Used directly in public QR verification URLs (<span class="font-mono">/verify/CODE</span>).</p>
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

    <!-- Batch Ghat / Collection Photo -->
    <div class="pt-5 border-t border-slate-100 space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <span class="block font-semibold text-slate-800">Ghat Collection Photo</span>
                <span class="block text-[11px] text-slate-500">Photographic proof displayed on batch details and public QR verification.</span>
            </div>
            <div class="flex rounded-md bg-slate-100 p-0.5 text-xs w-fit">
                <button type="button"
                        @click="imageSource = 'file'"
                        :class="imageSource === 'file' ? 'bg-white text-slate-900 shadow-xs font-medium' : 'text-slate-600'"
                        class="px-2.5 py-1 rounded transition">
                    Upload File
                </button>
                <button type="button"
                        @click="imageSource = 'url'"
                        :class="imageSource === 'url' ? 'bg-white text-slate-900 shadow-xs font-medium' : 'text-slate-600'"
                        class="px-2.5 py-1 rounded transition">
                    Image URL
                </button>
            </div>
        </div>

        <div x-show="imageSource === 'file'">
            <input type="file"
                   name="image_file"
                   accept="image/*"
                   @change="handleImageSelect($event)"
                   class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border file:border-slate-300 file:text-xs file:font-medium file:bg-white file:text-slate-700 hover:file:bg-slate-50 file:cursor-pointer" />
            <p class="text-[11px] text-slate-400 mt-1">Supported: JPG, PNG, WEBP, GIF up to 5 MB.</p>
            @error('image_file')
                <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div x-show="imageSource === 'url'" x-cloak>
            <input type="text"
                   name="image_url"
                   value="{{ old('image_url', $defaultImagePath) }}"
                   :disabled="imageSource !== 'url'"
                   @input="previewUrl = $event.target.value; removeImage = false"
                   placeholder="/images/ganga-holy-waters.jpg or https://..."
                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
            @error('image_url')
                <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div x-show="previewUrl && !removeImage" x-cloak class="flex flex-wrap items-center justify-between gap-3 p-3 rounded-lg bg-slate-50 border border-slate-200">
            <div class="flex items-center gap-3">
                <div class="w-20 h-14 rounded-lg overflow-hidden border border-slate-200 bg-white shrink-0">
                    <img :src="previewUrl" alt="Batch ghat preview" class="w-full h-full object-cover">
                </div>
                <span class="text-[11px] text-slate-500">Current ghat photo preview</span>
            </div>
            @if ($isEdit && $batch->image)
                <label class="flex items-center gap-1.5 text-[11px] text-rose-700 font-medium cursor-pointer">
                    <input type="checkbox"
                           name="remove_image"
                           value="1"
                           x-model="removeImage"
                           class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                    <span>Remove photo</span>
                </label>
            @endif
        </div>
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
