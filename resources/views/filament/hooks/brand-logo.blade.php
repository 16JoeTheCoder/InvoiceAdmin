@if ($company->logo_path)
    <img src="{{ $company->logoUrl() }}" alt="{{ $company->name }}" style="height:2rem;max-width:11rem;object-fit:contain">
@else
    <span style="display:inline-flex;align-items:center;gap:.5rem;font-weight:600;letter-spacing:-.01em">
        <img src="{{ $company->logoUrl() }}" alt="" style="height:1.75rem;width:1.75rem;border-radius:.4rem">
        Kairos ERP
    </span>
@endif
