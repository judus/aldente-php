<!doctype html>
<html lang="en"><head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Werft Studio</title>
@foreach($entry['css'] as $css)
<link rel="stylesheet" href="{{ route('werft.asset', basename($css), false) }}">
@endforeach
</head><body style="margin:0;background:#10161e">
<div id="root" @if($keys) data-workflow-keys @endif @if($editor) data-source-editor @endif data-werft="{{ route('werft.studio', [], false) }}"></div>
<script type="module" src="{{ route('werft.asset', basename($entry['file']), false) }}"></script>
</body></html>
