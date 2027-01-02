<?php

namespace App\Support;

use Closure;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Js;

/**
 * A "Print" button for a PDF: the file loads in a hidden frame and the
 * browser's print window opens. A phone cannot print from a frame, so there
 * the file opens and is printed from the phone's own menu.
 */
class PdfPrint
{
    /** @param  Closure(Model): string  $url  the PDF of a record, on the same address as the page */
    public static function action(Closure $url): Action
    {
        return Action::make('print')
            ->label(__('Print'))
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->alpineClickHandler(fn (Model $record): string => static::script($url($record)));
    }

    /** Single quotes only: it is written into an HTML attribute. */
    public static function script(string $url): string
    {
        return '(() => { const url = '.Js::from($url).';'
            .' if (/Android|iPhone|iPad|iPod/i.test(navigator.userAgent) || (navigator.maxTouchPoints > 1 && /Mac/.test(navigator.userAgent))) { window.open(url, \'_blank\'); return; }'
            .' document.getElementById(\'zz-print-frame\')?.remove();'
            .' const frame = document.createElement(\'iframe\');'
            .' frame.id = \'zz-print-frame\';'
            .' frame.style.cssText = \'position:fixed;right:0;bottom:0;width:0;height:0;border:0\';'
            .' frame.onload = () => { try { frame.contentWindow.focus(); frame.contentWindow.print(); } catch (error) { window.open(url, \'_blank\'); } };'
            .' frame.src = url;'
            .' document.body.appendChild(frame); })()';
    }
}
