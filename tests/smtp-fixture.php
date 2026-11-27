<?php
// Local SMTP sink: never relays any message to the Internet.
$server=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
if(!$server)exit(1);
echo substr(strrchr(stream_socket_get_name($server,false),':'),1)."\n";flush();
while($client=@stream_socket_accept($server,3)){
    stream_set_timeout($client,5);fwrite($client,"220 localhost test\r\n");$message='';$data=false;
    while(($line=fgets($client))!==false){
        if($data){if($line===".\r\n"){file_put_contents($argv[1],json_encode($message)."\n",FILE_APPEND);$data=false;fwrite($client,"250 accepted\r\n");}else$message.=$line;continue;}
        if(str_starts_with($line,'EHLO'))fwrite($client,"250 localhost\r\n");
        elseif(str_starts_with($line,'DATA')){fwrite($client,"354 data\r\n");$data=true;}
        elseif(str_starts_with($line,'QUIT')){fwrite($client,"221 bye\r\n");break;}
        else fwrite($client,"250 OK\r\n");
    }fclose($client);
}fclose($server);
