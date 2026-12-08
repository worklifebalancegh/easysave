<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>2FA Challenge | {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 h-screen flex items-center justify-center">

  <div class="bg-white p-8 rounded-lg shadow-md w-full max-w-md" x-data="{ recovery: false }">
      <h2 class="text-2xl font-bold mb-4" x-show="!recovery">2FA Challenge</h2>
      <h2 class="text-2xl font-bold mb-4" x-show="recovery">Recovery Code</h2>

      <form method="POST" action="{{ route('two-factor.login') }}">
          @csrf
          <div class="mb-4" x-show="!recovery">
              <label class="block text-sm font-bold mb-2">Authenticator Code</label>
              <input type="text" name="code" class="w-full border p-2 rounded" autofocus>
          </div>

          <div class="mb-4" x-show="recovery">
              <label class="block text-sm font-bold mb-2">Recovery Code</label>
              <input type="text" name="recovery_code" class="w-full border p-2 rounded">
          </div>

          <div class="flex items-center justify-between">
              <button type="button" class="text-sm text-blue-600 underline"
                  x-show="!recovery" @click="recovery = true">Use a recovery code</button>
              <button type="button" class="text-sm text-blue-600 underline"
                  x-show="recovery" @click="recovery = false">Use an authenticator code</button>

              <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">Verify</button>
          </div>
      </form>
  </div>

</body>
</html>
