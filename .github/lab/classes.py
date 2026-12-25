import sys,collections,json
import xml.etree.ElementTree as E
f=collections.Counter()
for tc in E.parse(sys.argv[1]).iter('testcase'):
    f[tc.get('class')]+=float(tc.get('time') or 0)
for k,v in f.items(): print('CLS',k,round(v,2))
