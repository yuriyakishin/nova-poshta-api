# Tracking status codes

`TrackingDocument.getStatusDocuments` returns `StatusCode`. The library maps it to
`Yu\NovaPoshtaApi\Enum\TrackingStatusCode`; an unknown code gives `null` and is treated as not final.

| Code | Enum case | Nova Poshta text (UA) | Final |
|---|---|---|---|
| 1 | `Created` | Відправник самостійно створив цю накладну, але ще не надав до відправки | |
| 2 | `Deleted` | Видалено | yes |
| 3 | `NotFound` | Номер не знайдено | |
| 4 | `InSenderCity` | Відправлення у місті ХХXХ (міжобласні відправлення) | |
| 41 | `InSenderCityLocal` | Відправлення у місті ХХXХ («Локал стандарт», «Локал експрес») | |
| 5 | `OnTheWayToCity` | Відправлення прямує до міста YYYY | |
| 6 | `InRecipientCity` | Відправлення у місті YYYY, орієнтовна доставка до ВІДДІЛЕННЯ-XXX dd-mm | |
| 7 | `ArrivedAtWarehouse` | Прибув на відділення | |
| 8 | `ArrivedAtPostomat` | Прибув на відділення (завантажено в Поштомат) | |
| 9 | `Received` | Відправлення отримано | delivered |
| 10 | `ReceivedMoneyTransferPending` | Відправлення отримано; протягом доби надійде SMS про грошовий переказ | delivered |
| 11 | `ReceivedMoneyTransferPaid` | Відправлення отримано; грошовий переказ видано одержувачу | delivered |
| 12 | `BeingPacked` | Нова пошта комплектує ваше відправлення | |
| 15 | `OnTheWayToUkraine` | Відправлення вже в дорозі до України | |
| 101 | `OnTheWayToRecipient` | На шляху до одержувача | |
| 102 | `RefusedReturnOrdered` | Відмова від отримання (відправником створено замовлення на повернення) | returned |
| 103 | `Refused` | Відмова від отримання | returned |
| 104 | `AddressChanged` | Змінено адресу | |
| 105 | `StorageStopped` | Припинено зберігання | returned |
| 106 | `ReceivedReturnCreated` | Одержано і створено ЕН зворотної доставки | delivered |
| 107 | `MovedFromPickupPoint` | Відправлення переміщено з пункту видачі (PUDO) до основного відділення | |
| 111 | `DeliveryFailed` | Невдала спроба доставки через відсутність одержувача або зв'язку з ним | |
| 112 | `DeliveryRescheduled` | Дата доставки перенесена одержувачем | |
| 124 | `Destroyed` | Знищено внаслідок ворожої атаки | lost |

Final = delivered + returned + lost + deleted. Code 3 is not final: a new waybill may not be visible yet.
