<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard</title>
    <!-- Tailwind CSS CDN for styling -->
    <script src="https://tailwindcss.com"></script>
</head>
<body class="bg-gray-100 font-sans">

    <div class="flex h-screen">
        <!-- Sidebar Navigation -->
        <aside class="w-64 bg-gray-800 text-white flex flex-col justify-between p-4">
            <div>
                <div class="text-2xl font-bold mb-6 text-center tracking-wider">My App</div>
                <nav class="space-y-2">
                    <a href="#" class="block py-2.5 px-4 rounded bg-gray-900 text-white">Dashboard</a>
                    <a href="#" class="block py-2.5 px-4 rounded hover:bg-gray-700 transition">Profile</a>
                    <a href="#" class="block py-2.5 px-4 rounded hover:bg-gray-700 transition">Settings</a>
                </nav>
            </div>

            <!-- Secure Logout Form & Button -->
            <div>
                <form method="POST" action="{{ route('logout') }}" id="logout-form">
                    @csrf
                    <a href="{{ route('logout') }}"
                       class="block text-center py-2.5 px-4 rounded bg-red-600 hover:bg-red-700 font-medium transition duration-200"
                       onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                        Logout
                    </a>
                </form>
            </div>
        </aside>

        <!-- Main Content Area -->
        <main class="flex-1 p-8 overflow-y-auto">
            <header class="flex justify-between items-center border-b pb-4 mb-6">
                <h1 class="text-3xl font-semibold text-gray-800">Dashboard</h1>
                <div class="text-sm text-gray-600">
                    Welcome back, <strong class="text-gray-900">{{ Auth::user()->name }}</strong>!
                </div>
            </header>

            <!-- Dashboard Widgets Panel -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200">
                    <h3 class="text-lg font-bold text-gray-700">Total Projects</h3>
                    <p class="text-3xl font-extrabold text-blue-600 mt-2">12</p>
                </div>
                <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200">
                    <h3 class="text-lg font-bold text-gray-700">Messages</h3>
                    <p class="text-3xl font-extrabold text-green-600 mt-2">4 New</p>
                </div>
                <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200">
                    <h3 class="text-lg font-bold text-gray-700">Account Status</h3>
                    <p class="text-3xl font-extrabold text-purple-600 mt-2">Active</p>
                </div>
            </div>
        </main>
    </div>

</body>
</html>
