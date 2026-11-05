<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetAdminLocale;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** GET admin/language/{locale}: the ERP admin's English / বাংলা switch; back to the same page. */
class AdminLocaleController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, SetAdminLocale::LOCALES, true), 404);

        $request->session()->put(SetAdminLocale::SESSION_KEY, $locale);

        $previous = url()->previous();
        $target = parse_url($previous, PHP_URL_HOST) === $request->getHost() && $previous !== $request->fullUrl()
            ? $previous
            : Filament::getPanel('admin')->getUrl();

        return redirect()->to($target);
    }
}
