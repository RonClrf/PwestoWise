<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }} | PwestoWise</title>
</head>
<body>
    <main>
        <h1>{{ $heading }}</h1>
        <p>{{ $message }}</p>
        <p><a href="{{ route('pwestowise.home') }}">Open the planner</a></p>
    </main>
</body>
</html>
