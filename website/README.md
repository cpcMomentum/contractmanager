# Neuigkeiten für werkwolke.de

Das Backend liest `news.json` am Release-Tag und stellt die Einträge ohne weitere Freigabe online (Vertrag `website-news-v1`).

Vor jedem Release:

1. Einträge für die neue Version schreiben, höchstens drei, höchstens einer mit Bild. Ein Wartungsrelease bekommt keinen Eintrag.
2. Das Bild nach `website/news/` legen: Querformat, 800 bis 2400 Pixel breit, höchstens 400 KB, nur Demo-Daten.
3. `npm run website:check` ausführen.
4. Texte und Bild zusammen mit dem Changelog zur Freigabe vorlegen, bevor das Tag gesetzt wird.

Frühere Einträge bleiben mit `id` und `version` stehen. Der Ordner gehört nicht ins App-Paket.
