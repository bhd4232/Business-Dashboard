#!/usr/bin/env python3
"""
Builds resources/fonts/anek-bangla/AnekBangla-{Regular,Bold}.ttf, the Anek Bangla files the order summary PDF
uses (App\\Services\\OrderSummaryCardPdfService, written with mPDF, 2026-11-13).

Why they exist: the ERP ships Anek Bangla as three variable woff2 subsets (bengali, latin, latin-ext) for the browser,
and mPDF needs ordinary static TrueType files. The files here are made from those same woff2 files (SIL Open Font
License, see OFL.txt) by:
  1. fixing the weight (Regular 400, Bold 700);
  2. putting the three subsets into one font (glyphs only; the Bengali subset's shaping tables are kept);
  3. two changes to the shaping tables that do not change what the font does, only how mPDF can read it:
     - a "context substitution, format 3" rule is the same as a "chaining context, format 3" rule with nothing to
       look behind or ahead for, and mPDF cannot read the first kind;
     - mPDF keeps ONE feature per first lookup number, so 'blws' (starts with lookup 16, like 'vatu') and 'pres'
       (starts with 18, like 'cjct') were lost, and with them the special u-kar / ri-kar forms (হু, শু, রু, সু ...).
       The lookups of those two features are listed in another order so every feature starts with its own lookup
       (a feature's lookups are applied in lookup order whatever order they are listed in).

Run (needs: pip install fonttools brotli):
    python3 scripts/build-anek-bangla-ttf.py
"""
import os
import sys
import tempfile

from fontTools.merge import Merger, Options
from fontTools.ttLib import TTFont
from fontTools.ttLib.tables import otTables as ot
from fontTools.varLib import instancer

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
FONTS = os.path.join(ROOT, 'resources', 'fonts', 'anek-bangla')
WEIGHTS = (('Regular', 400), ('Bold', 700))


def static(part, weight):
    font = TTFont(os.path.join(FONTS, f'anek-bangla-{part}-wght-normal.woff2'))
    instance = instancer.instantiateVariableFont(font, {'wght': weight}, inplace=False, updateFontNames=False)
    instance.flavor = None
    return instance


def context_format3_to_chain(font):
    for lookup in font['GSUB'].table.LookupList.Lookup:
        if lookup.LookupType != 5:
            continue
        converted = []
        for sub in lookup.SubTable:
            if sub.Format != 3:
                converted.append(sub)
                continue
            chain = ot.ChainContextSubst()
            chain.Format = 3
            chain.BacktrackCoverage = []
            chain.InputCoverage = list(sub.Coverage)
            chain.LookAheadCoverage = []
            chain.SubstLookupRecord = list(sub.SubstLookupRecord)
            converted.append(chain)
        if all(sub.Format == 3 for sub in lookup.SubTable):
            lookup.LookupType = 6
        lookup.SubTable = converted


def unique_first_lookups(font):
    records = font['GSUB'].table.FeatureList.FeatureRecord

    for script in font['GSUB'].table.ScriptList.ScriptRecord:
        default = script.Script.DefaultLangSys

        if not default:
            continue

        for _ in range(100):
            firsts = {}

            for index in default.FeatureIndex:
                lookups = records[index].Feature.LookupListIndex
                firsts.setdefault(lookups[0] if lookups else None, []).append(index)

            clash = next((group for first, group in firsts.items() if first is not None and len(group) > 1), None)

            if clash is None:
                break

            # Rotate the feature with the most lookups: it can start with another one, a one-lookup feature cannot.
            longest = max(clash, key=lambda index: len(records[index].Feature.LookupListIndex))
            lookups = records[longest].Feature.LookupListIndex

            if len(lookups) < 2:
                raise SystemExit('Two one-lookup features start with the same lookup; this font needs another fix.')

            lookups.append(lookups.pop(0))


def main():
    for label, weight in WEIGHTS:
        bengali, latin, extra = (static(p, weight) for p in ('bengali', 'latin', 'latin-ext'))
        context_format3_to_chain(bengali)
        unique_first_lookups(bengali)
        layout = {tag: bengali[tag] for tag in ('GSUB', 'GPOS', 'GDEF')}

        with tempfile.TemporaryDirectory() as tmp:
            paths = []
            for name, font in (('b', bengali), ('l', latin), ('e', extra)):
                path = os.path.join(tmp, name + '.ttf')
                font.save(path)
                paths.append(path)
            merged = Merger(Options(drop_tables=['GSUB', 'GPOS', 'GDEF'])).merge(paths)

        for tag, table in layout.items():
            merged[tag] = table

        for record in list(merged['name'].names):
            if record.nameID in (1, 16):
                record.string = 'Anek Bangla'
            elif record.nameID in (2, 17):
                record.string = label
            elif record.nameID == 4:
                record.string = f'Anek Bangla {label}'
            elif record.nameID == 6:
                record.string = f'AnekBangla-{label}'
            elif record.nameID == 3:
                record.string = f'AnekBangla-{label}-static'

        merged['OS/2'].usWeightClass = weight
        out = os.path.join(FONTS, f'AnekBangla-{label}.ttf')
        merged.save(out)
        print('wrote', out, os.path.getsize(out), 'bytes')


if __name__ == '__main__':
    sys.exit(main())
