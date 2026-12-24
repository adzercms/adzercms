#!/usr/bin/env -S uv run --script
# /// script
# requires-python = ">=3.12"
# dependencies = ["pymorphy3", "DAWG2"]
# ///
import argparse
import collections
from pathlib import Path

from pymorphy3.dawg import ConditionalProbDistDAWG
from pymorphy3.opencorpora_dict.compile import compile_parsed_dict
from pymorphy3.opencorpora_dict.parse import ParsedDictionary
from pymorphy3.opencorpora_dict.storage import load_meta, save_compiled_dict, write_meta

TAGS = {
    '1': 'ADJF', '2': 'ADVB', '4': 'PRCL', '8': 'CONJ', '16': 'CONJ', '32': 'ADJF,Apro', '64': 'PRCL',
    '128': 'NOUN', '256': 'PREP', '512': 'NPRO', '1024': 'VERB',
}
UNIVERSAL = {
    'ADJ': 'ADJF', 'ADP': 'PREP', 'ADV': 'ADVB', 'AUX': 'PRCL', 'CCONJ': 'CONJ', 'DET': 'ADJF,Apro',
    'NOUN': 'NOUN', 'PRON': 'NPRO', 'SCONJ': 'CONJ', 'VERB': 'VERB',
}
GRAMMEMES = [[name, '', name, name] for name in ('ADJF', 'ADVB', 'Apro', 'CONJ', 'NOUN', 'NPRO', 'PRCL', 'PREP', 'VERB')]
BASE = '1'


def lexemes(path):
    forms = collections.defaultdict(dict)
    for line in path.open(encoding='utf-8'):
        form, category, inflection, entry, base, _ = line.rstrip('\n').split('|')
        if not form.isalpha() or not base.isalpha() or sum(map(str.isupper, base)) > 1:
            continue
        lexeme = forms[entry, category, base.lower()]
        if inflection == BASE:
            lexeme.setdefault(base.lower())
        lexeme.setdefault(form.lower())
    unique = {}
    for (_, category, base), lexeme in forms.items():
        words = [base, *sorted(lexeme.keys() - {base})]
        unique.setdefault((TAGS[category], *words))
    return {str(number): [(word, tag) for word in words] for number, (tag, *words) in enumerate(sorted(unique), 1)}


def probabilities(paths, words):
    counts = collections.defaultdict(collections.Counter)
    for path in paths:
        for line in path.open(encoding='utf-8'):
            fields = line.split('\t')
            if len(fields) > 3 and fields[0].isdigit():
                word, tag = fields[1].lower(), UNIVERSAL.get(fields[3])
                if tag in words.get(word, ()):
                    counts[word][tag] += 1
    for word, found in sorted(counts.items()):
        tags = words[word]
        if len(tags) > 1:
            for tag in sorted(tags):
                yield (word, tag), (found[tag] + 1) / (found.total() + len(tags))


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('release')
    parser.add_argument('inflections', type=Path)
    parser.add_argument('corpus', type=Path, nargs='+')
    arguments = parser.parse_args()

    data = Path(__file__).with_name('data')
    data.mkdir(exist_ok=True)
    entries = lexemes(arguments.inflections)
    words = collections.defaultdict(set)
    for lexeme in entries.values():
        for word, tag in lexeme:
            words[word].add(tag)
    compiled = compile_parsed_dict(ParsedDictionary(entries, [], GRAMMEMES, arguments.release, arguments.release), {'paradigm_prefixes': ['']})
    save_compiled_dict(compiled, str(data), source_name='SPECIALIST Lexicon', language_code='en')
    ConditionalProbDistDAWG(probabilities(arguments.corpus, words)).save(str(data / 'p_t_given_w.intdawg'))
    meta = load_meta(data / 'meta.json')
    del meta['compiled_at'], meta['gramtab_formats']['opencorpora-ext']
    write_meta(data / 'meta.json', {**meta, 'P(t|w)': True})
    for extra in ('grammemes.json', 'gramtab-opencorpora-ext.json'):
        (data / extra).unlink()


main()
