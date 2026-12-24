<div id="confirm-dialog" style="display: none"
     class="fixed inset-0 z-[90] items-center justify-center bg-slate-900/50 p-4"
     role="dialog" aria-modal="true" aria-labelledby="confirm-dialog-title" aria-describedby="confirm-dialog-message">
    <div class="max-h-[calc(100dvh-2rem)] w-full max-w-md overflow-y-auto rounded-2xl bg-white p-5 shadow-xl sm:p-6">
        <h2 id="confirm-dialog-title" class="text-base font-semibold text-slate-900">Please confirm</h2>
        <p id="confirm-dialog-message" data-confirm-message class="mt-2 break-words text-sm text-slate-600"></p>
        <div class="mt-5 flex flex-wrap justify-end gap-2">
            <button type="button" data-confirm-cancel
                    class="min-h-[44px] rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Cancel
            </button>
            <button type="button" data-confirm-accept
                    class="min-h-[44px] rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-700">
                Confirm
            </button>
        </div>
    </div>
</div>
