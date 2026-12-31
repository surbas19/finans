# Portföy işlem satırı: "Denklem satırı"

Kullanıcı seçimi 2026-12-31 (5 tasarımdan 2; "pay" yerine "lot"). Tasarım: https://claude.ai/artifact/QrBHbuDnNqwBK3PSvPRL9P

- Satır (`IslemListesi`): varlık + tutar; büyük "120 lot × ₺214,30" (adet mavi, birim fiyat mor); tür, kısa tarih, hesap, işlem no. Tür rengi logonun köşesindeki rozette de.
- Not, komisyon, kayıt zamanı ve dahil / hariç işlem özetinde (`IslemOzetiDialog`). Aramada not satırda da görünür. Masaüstünde satır sonu düğmeleri durur.
- Birim her yerde "lot" (`varliklar.birim`, migration `2026_12_31_000200`).

## Sonraki adım
Yok. İşlem özeti penceresi: [deger-yolu.md](deger-yolu.md); hesaptaki varlık satırı: [varlik-satiri.md](varlik-satiri.md).
