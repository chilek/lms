#!/bin/bash
#
file='lms-links-test.modules';
tmpfile='lms-links-temp'
usr='lmsuser';
pwd='lmspassword';
url='http://adresip'

grep 'link' ../lib/menu.php | grep -v ui_lang | cut -d"'" -f4 | sort | uniq > $file

for i in `cat $file`
do
	curl -s --data-urlencode "loginform[login]=${usr}" --data-urlencode "loginform[pwd]=${pwd}" "$url/$i" > $tmpfile
done

rm $file;
rm $tmpfile;
