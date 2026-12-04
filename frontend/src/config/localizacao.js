import { L10n, loadCldr, setCulture } from '@syncfusion/ej2-base'
import ptBR from '@syncfusion/ej2-locale/src/pt-BR.json'
import numberingSystems from '@syncfusion/ej2-cldr-data/supplemental/numberingSystems.json'
import caGregorian from '@syncfusion/ej2-cldr-data/main/pt/ca-gregorian.json'
import numbers from '@syncfusion/ej2-cldr-data/main/pt/numbers.json'
import timeZoneNames from '@syncfusion/ej2-cldr-data/main/pt/timeZoneNames.json'

// Os dados do CLDR vêm como "pt" (português do Brasil); os componentes pedem "pt-BR".
const comoPtBR = (json) => ({ main: { 'pt-BR': json.main.pt } })

loadCldr(numberingSystems, comoPtBR(caGregorian), comoPtBR(numbers), comoPtBR(timeZoneNames))
L10n.load(ptBR)

// Todos os componentes Syncfusion (calendário, agenda, grade) passam a usar português.
setCulture('pt-BR')
