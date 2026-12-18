@if (session(\App\Http\Controllers\GoogleAuthController::ERROR))
    <div role="alert" style="border:1px solid #dc2626;border-radius:.5rem;padding:.75rem 1rem;color:#dc2626;font-size:.875rem">
        {{ session(\App\Http\Controllers\GoogleAuthController::ERROR) }}
    </div>
@endif
