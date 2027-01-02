#!/usr/bin/env python3
"""Builds inc/related-articles.json: for each article, the articles most
worth reading after it.

Score: each glossary term both articles use counts for more the rarer it is
across the site (so "Quran" counts for little and "Kharijites" for a lot),
plus three for the same section and one for the same part of the reading
order. The six best are kept, so the Keep reading grid fills two rows of three.
Run it after adding or changing articles:  python3 bin/build-related.py
"""
import glob
import html
import json
import math
import os
import re

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
KEEP = 6  # cards in the Keep reading grid: two rows of three (inc/features.php)

# Topic of each article, from the seed list in inc/data/seed.json.
seed = json.load(open(os.path.join(ROOT, 'inc', 'data', 'seed.json'), encoding='utf-8'))
topic = {x['slug']: x['topic'] for x in seed.get('listicles', [])}

# Part of the reading order.
reading = open(os.path.join(ROOT, 'inc', 'reading.php'), encoding='utf-8').read()
part = {}
for i, block in enumerate(re.findall(r"'slugs'\s+=> array\((.*?)\)", reading, re.S)):
    for slug in re.findall(r"'([^']+)'", block):
        part[slug] = i

# Glossary terms and the common English words never linked.
stop = set(re.findall(r"'([^']+)'", re.search(r"\$words = array\((.*?)\);", open(os.path.join(ROOT, 'inc', 'glossary-links.php'), encoding='utf-8').read(), re.S).group(1)))
terms = []
for f in glob.glob(os.path.join(ROOT, 'inc', 'glossary-data', '*.json')):
    for entry in json.load(open(f, encoding='utf-8')):
        names = [n.replace('’', "'") for n in [entry['title']] + entry.get('aliases', []) if len(n) >= 4 and n.lower() not in stop]
        if names:
            terms.append((entry['slug'], names))

text = {}
for f in glob.glob(os.path.join(ROOT, 'content', '*.json')):
    body = json.load(open(f, encoding='utf-8'))['content']
    raw = re.sub(r'<!--.*?-->', '', body, flags=re.S)
    paragraphs = re.findall(r'<p>(.*?)</p>', raw, re.S)
    text[os.path.basename(f)[:-5]] = html.unescape(' '.join(re.sub(r'<[^>]+>', '', p) for p in paragraphs)).replace('’', "'")

used = {}
for slug, body in text.items():
    used[slug] = {t for t, names in terms if any(re.search(r'(?<![\w])' + re.escape(n) + r'(?![\w])', body, re.I) for n in names)}

df = {}
for terms_used in used.values():
    for t in terms_used:
        df[t] = df.get(t, 0) + 1

weight = {t: math.log(len(text) / n) for t, n in df.items()}

# Hand-picked first choices where the score alone reads oddly.
PINS = {
    'can-god-die': ['can-god-become-a-man'],
    'does-the-virgin-birth-make-jesus-divine': ['can-god-become-a-man'],
    'jesus-sign-of-the-hour': ['did-jesus-know-the-hour'],
    'end-of-the-world-prediction': ['did-jesus-know-the-hour'],
    'trinity-in-the-hebrew-bible-tested': ['echad-and-the-shema'],
    'is-yahweh-the-same-as-allah': ['echad-and-the-shema'],
    'camel-urine-hadith': ['black-seed-hadith'],
    'fly-hadith-and-adult-suckling': ['black-seed-hadith'],
    'quran-science-claims-graded': ['quran-backbone-and-ribs'],
    'sun-muddy-spring-and-fixed-earth': ['quran-backbone-and-ribs'],
    'holy-war-in-the-bible': ['deuteronomy-marry-her-rapist'],
    'honour-killing-and-islamic-law': ['deuteronomy-marry-her-rapist'],
    'ezekiel-twenty-three-allegory': ['deuteronomy-marry-her-rapist'],
    'islamophobia-facts': ['taqiyya-myths', 'war-and-killing-in-islam', 'islam-religion-of-peace', 'crusades-facts'],
    'taqiyya-myths': ['kharijites-and-takfir', 'war-and-killing-in-islam', 'islamophobia-facts', 'islam-religion-of-peace'],
    'does-the-quran-allow-wife-beating': ['hijab-and-modesty', 'child-marriage-in-islam', 'questions-about-aisha', 'quranic-ethics'],
    'hijab-and-modesty': ['does-the-quran-allow-wife-beating', 'questions-about-aisha', 'women-in-the-prophets-life', 'islamophobia-facts'],
    'women-in-the-prophets-life': ['questions-about-aisha', 'companions-who-started-with-nothing', 'does-the-quran-allow-wife-beating', 'hijab-and-modesty'],
    'kharijites-and-takfir': ['taqiyya-myths', 'war-and-killing-in-islam', 'islam-religion-of-peace', 'apostasy-in-islam'],
    'war-and-killing-in-islam': ['islam-religion-of-peace', 'kharijites-and-takfir', 'crusades-facts', 'jizya'],
    'mosques-adapt-to-place': ['islamic-art-and-the-one-god', 'islam-in-china', 'dome-inscriptions', 'before-your-first-friday-prayer'],
    'islamic-art-and-the-one-god': ['mosques-adapt-to-place', 'dome-inscriptions', 'who-is-allah', 'islam-in-china'],
    'sharia-and-hudud': ['apostasy-in-islam', 'why-no-interest', 'war-and-killing-in-islam', 'jizya'],
    'why-no-interest': ['sharia-and-hudud', 'quranic-ethics', 'jizya', 'instruments-islamic-world'],
    'six-articles-of-faith': ['who-is-allah', 'five-pillars-explained', 'fate-and-free-will', 'end-of-time'],
    'revelatory-exegesis': ['seal-of-the-prophets', 'christian-twin-of-the-islamic-dilemma', 'matthew-fulfilment-quotations-checked', 'islamic-dilemma'],
    'seal-of-the-prophets': ['revelatory-exegesis', 'covenant-of-the-prophets', 'nabi-and-rasul', 'islamic-dilemma'],
    'covenant-of-the-prophets': ['seal-of-the-prophets', 'ask-those-who-read-the-scripture', 'quran-verses-on-torah-and-gospel', 'deuteronomy-prophecy-and-the-paraclete'],
    'ask-those-who-read-the-scripture': ['torah-on-the-cushion-hadith', 'covenant-of-the-prophets', 'islamic-dilemma', 'quran-verses-on-torah-and-gospel'],
    'can-god-become-a-man': ['can-god-die', 'gods-attributes-and-anthropomorphism', 'jesus-not-god', 'does-the-virgin-birth-make-jesus-divine'],
    'did-jesus-know-the-hour': ['jesus-sign-of-the-hour', 'jesus-not-god', 'where-did-jesus-say-he-is-god', 'end-of-the-world-prediction'],
    'deuteronomy-marry-her-rapist': ['women-in-islamic-law-testimony-inheritance', 'honour-killing-and-islamic-law', 'holy-war-in-the-bible', 'ezekiel-twenty-three-allegory'],
    'echad-and-the-shema': ['trinity-in-the-hebrew-bible-tested', 'did-jews-before-jesus-believe-in-the-trinity', 'is-yahweh-the-same-as-allah', 'jesus-not-god'],
    'black-seed-hadith': ['camel-urine-hadith', 'fly-hadith-and-adult-suckling', 'quran-science-claims-graded', 'magic-jinn-and-satan-hadiths'],
    'quran-backbone-and-ribs': ['quran-science-claims-graded', 'sun-muddy-spring-and-fixed-earth', 'islam-and-evolution', 'natural-world-verses'],
    'did-jews-before-jesus-believe-in-the-trinity': ['echad-and-the-shema', 'trinity-in-the-hebrew-bible-tested', 'who-is-the-holy-spirit', 'jesus-the-word-of-god-in-the-quran', 'septuagint'],
    'did-muhammad-say-the-torah-was-uncorrupted': ['torah-on-the-cushion-hadith', 'does-islam-teach-the-bible-was-corrupted', 'quran-verses-on-torah-and-gospel', 'islamic-dilemma'],
    'quran-intercedes-on-judgement-day': ['uncreated-quran-and-the-logos', 'black-stone-and-kissing', 'end-of-time', 'jesus-the-word-of-god-in-the-quran'],
    'altar-in-islam': ['does-god-require-blood-to-forgive', 'hajj-rites-explained', 'did-abraham-build-the-kaaba', 'islamic-repentance-and-christian-atonement'],
    'test-of-a-prophet-in-deuteronomy': ['prophet-like-moses-from-israel', 'muhammad-false-prophet-claim', 'is-the-mahdi-the-antichrist', 'what-the-talmud-says-about-jesus'],
    'justin-martyr-missing-verses': ['early-christians-charged-others-with-corrupting-scripture', 'septuagint', 'bible-alteration-claim-before-islam', 'who-changed-the-bible'],
    'torah-on-the-cushion-hadith': ['ask-those-who-read-the-scripture', 'does-islam-teach-the-bible-was-corrupted', 'who-changed-the-bible', 'quran-verses-on-torah-and-gospel'],
    'who-changed-the-bible': ['does-islam-teach-the-bible-was-corrupted', 'bible-alteration-claim-before-islam', 'muhammad-never-wrote-it-down', 'manuscript-transmission'],
    'muhammad-never-wrote-it-down': ['who-changed-the-bible', 'uthman-copies', 'was-muhammad-illiterate-ummi', 'schacht-isnads-dating-hadith'],
    'ransom-bible-quran': ['crucifixion-quran', 'ishmael-in-the-quran-and-genesis', 'relationship-with-god'],
    'can-muslims-say-merry-christmas': ['can-a-muslim-befriend-a-non-muslim', 'quran-on-christians', 'christmas-traditions-historical-origins', 'was-jesus-born-on-christmas-day', 'principles-of-dawah-in-the-quran'],
    'christmas-traditions-historical-origins': ['was-jesus-born-on-christmas-day', 'christmas-quran-jesus-birth', 'can-muslims-say-merry-christmas', 'islamic-art-and-the-one-god'],
    'was-jesus-born-on-christmas-day': ['christmas-quran-jesus-birth', 'birth-of-jesus-in-surah-maryam', 'christmas-traditions-historical-origins', 'genealogies-of-jesus'],
    'christmas-quran-jesus-birth': ['birth-of-jesus-in-surah-maryam', 'does-the-virgin-birth-make-jesus-divine', 'was-jesus-born-on-christmas-day', 'jesus-the-word-of-god-in-the-quran'],
    'former-christian-ministers-who-embraced-islam': ['what-former-muslims-testimonies-show', 'no-compulsion-in-religion', 'before-you-convert-to-islam', 'quran-on-christians'],
    'from-atheism-to-islam': ['universe-demands-creator', 'why-does-god-allow-suffering', 'morality-without-god', 'why-people-convert-to-islam', 'who-is-allah'],
    'indonesian-conversion-stories': ['indonesia', 'why-people-convert-to-islam', 'before-you-convert-to-islam', 'no-compulsion-in-religion', 'former-christian-ministers-who-embraced-islam'],
    'opposition-to-islam-to-conversion': ['islamophobia-facts', 'former-christian-ministers-who-embraced-islam', 'why-people-convert-to-islam', 'what-former-muslims-testimonies-show'],
    'why-people-convert-to-islam': ['from-atheism-to-islam', 'indonesian-conversion-stories', 'fastest-growing-religion', 'before-you-convert-to-islam', 'no-compulsion-in-religion'],
    'maria-hertogh-natrah-case': ['indonesia', 'no-compulsion-in-religion', 'apostasy-in-islam', 'can-a-muslim-befriend-a-non-muslim'],
    'saul-of-tarsus-before-conversion': ['paul-claim-to-apostleship', 'paul-damascus-road-contradictions', 'paul-and-the-law', 'pauline-letters-authorship'],
    'paul-damascus-road-contradictions': ['paul-claim-to-apostleship', 'saul-of-tarsus-before-conversion', 'paul-peter-antioch-confrontation', 'pauline-letters-authorship'],
    'paul-peter-antioch-confrontation': ['paul-claim-to-apostleship', 'paul-and-food-offered-to-idols', 'paul-and-the-law', 'paul-james-faith-and-works'],
    'paul-james-faith-and-works': ['paul-and-the-law', 'paul-peter-antioch-confrontation', 'islamic-repentance-and-christian-atonement', 'does-god-require-blood-to-forgive'],
    'epimenides-paradox-in-titus': ['pauline-letters-authorship', 'paul-claim-to-apostleship', 'paul-james-faith-and-works'],
    'did-paul-receive-his-gospel-from-jesus': ['paul-claim-to-apostleship', 'paul-damascus-road-contradictions', 'paul-peter-antioch-confrontation', 'pauline-letters-authorship'],
    'paul-and-circumcision': ['paul-and-the-law', 'paul-james-faith-and-works', 'did-paul-receive-his-gospel-from-jesus', 'paul-claim-to-apostleship'],
    'pauline-teachings-that-shaped-christian-theology': ['paul-and-circumcision', 'original-sin', 'does-god-require-blood-to-forgive', 'jesus-not-god'],
    'jesus-prayed-at-night-and-before-dawn': ['jesus-prostrated-in-prayer', 'did-jesus-pray-to-whom', 'did-jesus-fast', 'jesus-and-the-sabbath'],
    'religious-practices-of-jesus-muslims-recognise': ['jesus-prayed-at-night-and-before-dawn', 'jesus-prostrated-in-prayer', 'did-jesus-fast', 'jesus-and-the-sabbath'],
    'what-is-eid-al-adha': ['hajj-rites-explained', 'altar-in-islam', 'ishmael-in-the-quran-and-genesis', 'does-god-require-blood-to-forgive'],
    'what-does-allahu-akbar-mean': ['who-is-allah', 'why-five-prayers', 'war-and-killing-in-islam', 'what-does-inshallah-mean'],
    'what-is-a-caliphate': ['ridda-wars-abu-bakr-fadak', 'kharijites-and-takfir', 'what-is-a-fatwa', 'scholars-who-shaped-islamic-study'],
    'kafir-meaning-in-islam': ['abrogation-and-the-sword-verse', 'jizya', 'kharijites-and-takfir', 'can-a-muslim-befriend-a-non-muslim'],
    'what-is-a-fatwa': ['sharia-and-hudud', 'what-is-a-caliphate', 'satanic-verses-report', 'scholars-who-shaped-islamic-study'],
    'what-does-inshallah-mean': ['bismillah', 'fate-and-free-will', 'what-does-allahu-akbar-mean', 'relationship-with-god'],
    'what-is-the-shahada': ['five-pillars-explained', 'before-you-convert-to-islam', 'what-is-shirk-in-islam', 'do-muslims-worship-muhammad'],
    'what-is-shirk-in-islam': ['who-is-allah', 'what-the-pagans-of-mecca-said-about-allah', 'what-is-the-shahada', 'black-stone-and-kissing'],
    'things-jesus-shared-with-his-disciples': ['where-did-jesus-say-he-is-god', 'was-jesus-worshipped-in-the-gospels', 'jesus-not-god', 'sons-of-god-in-the-bible'],
    'was-jesus-worshipped-in-the-gospels': ['things-jesus-shared-with-his-disciples', 'where-did-jesus-say-he-is-god', 'jesus-prostrated-in-prayer', 'oldest-bible-codices'],
    'things-i-dont-like-about-the-quran': ['worst-of-creatures-verse', 'can-muslims-greet-non-muslims', 'wives-are-a-tilth-verse', 'polygamy-in-the-bible-and-the-quran', 'mischief-in-the-land-verse', 'who-is-the-saviour-in-islam'],
    'curses-in-the-quran': ['things-i-dont-like-about-the-quran', 'worst-of-creatures-verse', 'a-god-who-hates', 'blasphemy-and-insults-to-the-prophet'],
    'worst-of-creatures-verse': ['quran-on-christians', 'will-every-non-muslim-go-to-hell', 'things-i-dont-like-about-the-quran', 'can-a-muslim-befriend-a-non-muslim'],
    'can-muslims-greet-non-muslims': ['can-a-muslim-befriend-a-non-muslim', 'can-muslims-say-merry-christmas', 'things-i-dont-like-about-the-quran', 'worst-of-creatures-verse'],
    'wives-are-a-tilth-verse': ['does-the-quran-allow-wife-beating', 'before-you-convert-women-and-marriage', 'women-in-islamic-law-testimony-inheritance', 'things-i-dont-like-about-the-quran'],
    'polygamy-in-the-bible-and-the-quran': ['women-in-islamic-law-testimony-inheritance', 'prophets-marriages-zaynab-and-others', 'wives-are-a-tilth-verse', 'things-i-dont-like-about-the-quran'],
    'mischief-in-the-land-verse': ['sharia-and-hudud', 'fighting-verses-in-context', 'war-and-killing-in-islam', 'things-i-dont-like-about-the-quran'],
    'who-is-the-saviour-in-islam': ['salvation-in-islam-by-works-claim', 'islamic-repentance-and-christian-atonement', 'does-god-require-blood-to-forgive', 'things-i-dont-like-about-the-quran'],
    'david-and-the-ninety-nine-ewes': ['muhammad-and-the-hebrew-prophets', 'talmud-midrash-apocrypha-borrowing', 'did-the-quran-say-muhammad-sinned', 'shared-prophets'],
    'isaac-ishmael-and-the-covenant': ['ishmael-in-the-quran-and-genesis', 'jeremiah-new-covenant-hebrews-and-the-quran', 'covenant-of-the-prophets', 'prophet-like-moses-from-israel'],
}

related = {}
for a in sorted(text):
    scored = []
    for b in text:
        if a == b:
            continue
        score = sum(weight[t] for t in used[a] & used[b]) + (3 if topic.get(a) == topic.get(b) else 0) + (1 if part.get(a) == part.get(b) else 0)
        scored.append((-score, b))
    picks = [x for x in PINS.get(a, []) if x in text and x != a]
    for _, b in sorted(scored):
        if len(picks) >= KEEP:
            break
        if b not in picks:
            picks.append(b)
    related[a] = picks[:KEEP]

json.dump(related, open(os.path.join(ROOT, 'inc', 'related-articles.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print(len(related), 'articles')
