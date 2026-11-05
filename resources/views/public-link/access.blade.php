<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Shared Item - SIMADU</title>
        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-slate-50 p-4 font-sans text-slate-800 antialiased sm:p-6">
        <div class="mx-auto w-full max-w-5xl space-y-6 rounded-2xl border border-slate-200 bg-white p-4 text-center shadow-xl sm:p-8">
            @php
                $item = $link->linkable;
                $isDoc = $item instanceof \App\Models\Document;
            @endphp

            <!-- Icon -->
            <div class="w-16 h-16 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center mx-auto shadow-sm">
                @if($isDoc)
                    <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                @else
                    <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/></svg>
                @endif
            </div>

            <div>
                <h1 class="text-xl font-bold text-slate-800 truncate max-w-full" title="{{ $item->nama }}">
                    {{ $item->nama }}
                </h1>
                <p class="text-slate-400 text-xs mt-1 uppercase tracking-widest font-semibold">Shared with you</p>
            </div>

            <!-- Details Block -->
            <div class="grid grid-cols-1 gap-4 rounded-xl border border-slate-100 bg-slate-50 p-4 text-left text-xs sm:grid-cols-2">
                @if($isDoc)
                    <div>
                        <span class="text-slate-400 font-semibold block uppercase tracking-wider">File Size</span>
                        <span class="text-slate-700 font-medium mt-0.5 block">{{ $item->formattedSize() }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block uppercase tracking-wider">File Type</span>
                        <span class="text-slate-700 font-medium mt-0.5 block truncate" title="{{ $item->mime_type }}">{{ $item->mime_type }}</span>
                    </div>
                @endif
                <div>
                    <span class="text-slate-400 font-semibold block uppercase tracking-wider">Shared By</span>
                    <span class="text-slate-700 font-medium mt-0.5 block">{{ $link->user?->nama }}</span>
                </div>
                <div>
                    <span class="text-slate-400 font-semibold block uppercase tracking-wider">Permission</span>
                    <span class="text-slate-700 font-medium mt-0.5 block capitalize">{{ $link->permission }}</span>
                </div>
            </div>

            <!-- Actions / Contents block -->
            @if($isDoc)
                @include('components.document-viewer', [
                    'document' => $item,
                    'streamUrl' => route('public.stream', $link->token),
                    'downloadUrl' => route('public.download', $link->token),
                    'canDownload' => $link->permission === 'editor',
                ])

                <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
                    @if($link->permission === 'editor')
                        <a href="{{ route('public.download', $link->token) }}" class="w-full sm:w-auto inline-flex items-center justify-center px-6 py-3 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-xl transition-all shadow-sm">
                            <svg class="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            Download File
                        </a>
                    @endif
                </div>
            @else
                <div class="text-left space-y-4">
                    <div class="bg-slate-50 border border-slate-100 rounded-xl p-4">
                        @php
                            $currentFolder = $currentFolder ?? $item;
                            $breadcrumbs = $breadcrumbs ?? [$item];
                            $subfolders = $subfolders ?? \App\Models\Folder::where('parent_id', $currentFolder->id)->orderBy('nama')->get();
                            $subdocs = $subdocs ?? \App\Models\Document::where('folder_id', $currentFolder->id)->orderBy('nama')->get();
                        @endphp

                        <div class="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between border-b border-slate-200 pb-3">
                            <div class="flex items-center gap-1.5 overflow-x-auto text-xs text-slate-600">
                                <svg class="w-4 h-4 text-amber-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/></svg>
                                @foreach($breadcrumbs as $bc)
                                    @if(!$loop->first)
                                        <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                    @endif
                                    @if($loop->last)
                                        <span class="font-bold text-slate-800 truncate max-w-[200px]" title="{{ $bc->nama }}">{{ $bc->nama }}</span>
                                    @else
                                        <a href="{{ route('public.access', ['token' => $link->token, 'folder' => ($bc->id === $item->id ? null : $bc->id)]) }}" class="text-indigo-600 hover:text-indigo-800 font-medium truncate max-w-[150px] transition-colors" title="{{ $bc->nama }}">
                                            {{ $bc->nama }}
                                        </a>
                                    @endif
                                @endforeach
                            </div>

                            @if($currentFolder && $currentFolder->id !== $item->id)
                                @php
                                    $parentFolderId = $currentFolder->parent_id === $item->id ? null : $currentFolder->parent_id;
                                @endphp
                                <a href="{{ route('public.access', ['token' => $link->token, 'folder' => $parentFolderId]) }}" class="inline-flex items-center text-xs font-semibold text-slate-600 hover:text-indigo-600 transition-colors shrink-0">
                                    <svg class="w-3.5 h-3.5 mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                                    Kembali ke Folder Sebelumnya
                                </a>
                            @endif
                        </div>

                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Isi Folder</h3>
                            <span class="text-[11px] text-slate-400 font-medium">
                                {{ $subfolders->count() }} Folder &bull; {{ $subdocs->count() }} File
                            </span>
                        </div>

                        @if($subfolders->isEmpty() && $subdocs->isEmpty())
                            <p class="text-slate-400 text-xs text-center py-4">Folder ini kosong.</p>
                        @else
                            <div class="divide-y divide-slate-100">
                                @foreach($subfolders as $sf)
                                    <a href="{{ route('public.access', ['token' => $link->token, 'folder' => $sf->id]) }}" class="group -mx-2 flex items-center justify-between rounded-lg px-2 py-2.5 transition-colors hover:bg-slate-100">
                                        <div class="flex items-center space-x-2 truncate">
                                            <svg class="w-4 h-4 text-amber-500 shrink-0 transition-transform group-hover:scale-110" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/></svg>
                                            <span class="font-medium text-slate-700 text-xs truncate group-hover:text-indigo-600">{{ $sf->nama }}</span>
                                        </div>
                                        <div class="flex items-center space-x-1 text-slate-400 group-hover:text-indigo-600">
                                            <span class="text-[10px] uppercase font-medium">Buka</span>
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                        </div>
                                    </a>
                                @endforeach
                                @foreach($subdocs as $sd)
                                    <div class="flex flex-col gap-2 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                        <div class="flex min-w-0 items-center space-x-2 sm:max-w-[65%]">
                                            <svg class="w-4 h-4 text-blue-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                            <span class="font-medium text-slate-700 text-xs truncate" title="{{ $sd->nama_file_asli }}">{{ $sd->nama_file_asli }}</span>
                                        </div>
                                        <div class="flex shrink-0 flex-wrap items-center gap-3">
                                            <span class="text-[10px] text-slate-400">{{ $sd->formattedSize() }}</span>
                                            @if($sd->isPreviewable())
                                                <a href="{{ route('public.stream-file', ['token' => $link->token, 'document' => $sd->id]) }}" target="_blank" class="text-slate-600 hover:text-indigo-800 text-xs font-semibold">Preview</a>
                                            @endif
                                            @if($link->permission === 'editor')
                                                <a href="{{ route('public.download-file', ['token' => $link->token, 'document' => $sd->id]) }}" class="text-indigo-600 hover:text-indigo-800 text-xs font-semibold">Download</a>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <div class="text-[10px] text-slate-400">
                Powered by SIMADU Document System
            </div>
        </div>
    </body>
</html>
