# Portföy özetinde hesaplar arası kaydırma

## İstek

Telefon ekranında portföy özetini sola veya sağa kaydırarak hesaplar arasında geçmek; seçilen "Katmanlı geçiş" tasarımını kullanmak.

## Plan

1. `OzetView.vue` içinde özet ve varlık alanlarına yatay dokunma hareketi ekle.
2. Kaydırma yönüne göre mevcut hesap seçimini değiştir; hesap çipleri ve `?hesap=` adresiyle senkronu koru.
3. Özet kartı ve varlık ayrıntılarında zıt yönlü, kısa katman animasyonu uygula; azaltılmış hareket tercihini gözet.

## Kabul

- Telefonda yatay kaydırma sonraki / önceki hesap görünümüne geçer.
- Mevcut hesap çipleri ve adres davranışı çalışmaya devam eder.
- Dikey kaydırma ve etkileşimli düğmeler hesap değiştirmez.
- Masaüstü görünümü değişmez; `prefers-reduced-motion` animasyonu kapatır.
