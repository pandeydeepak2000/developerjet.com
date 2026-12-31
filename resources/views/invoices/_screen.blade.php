{{-- Screen only: the A4 sheet, and the same sheet on a small phone. --}}
<style>
    .inv-sheet { max-width: 820px; margin: 0 auto; box-shadow: 0 2px 16px rgba(15, 23, 42, .14); }
    .inv-sheet .inv { padding: 40px 44px 34px; }
    @media (max-width: 640px) {
        .inv-sheet .inv { padding: 22px 14px 24px; font-size: 11px; }
        .inv-sheet .inv td, .inv-sheet .inv th { font-size: 11px; }
        .inv-sheet .inv img { width: 140px; }
        .inv-sheet .inv-ribbon { top: 24px; right: -64px; width: 210px; padding: 6px 0; font-size: 12px; }
        .inv-sheet .inv-seller { padding: 84px 0 0 8px; }
        .inv-sheet .inv-table td, .inv-sheet .inv-table th { padding: 6px 5px; }
        .inv-sheet .inv-amount { width: 36%; }
        .inv-sheet .inv-tx td, .inv-sheet .inv-tx th { padding: 6px 4px; font-size: 9.5px; }
    }
</style>
