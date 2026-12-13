/*
   Licensed to the Apache Software Foundation (ASF) under one or more
   contributor license agreements.  See the NOTICE file distributed with
   this work for additional information regarding copyright ownership.
   The ASF licenses this file to You under the Apache License, Version 2.0
   (the "License"); you may not use this file except in compliance with
   the License.  You may obtain a copy of the License at

       http://www.apache.org/licenses/LICENSE-2.0

   Unless required by applicable law or agreed to in writing, software
   distributed under the License is distributed on an "AS IS" BASIS,
   WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
   See the License for the specific language governing permissions and
   limitations under the License.
*/
var showControllersOnly = false;
var seriesFilter = "";
var filtersOnlySampleSeries = true;

/*
 * Add header in statistics table to group metrics by category
 * format
 *
 */
function summaryTableHeader(header) {
    var newRow = header.insertRow(-1);
    newRow.className = "tablesorter-no-sort";
    var cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 1;
    cell.innerHTML = "Requests";
    newRow.appendChild(cell);

    cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 3;
    cell.innerHTML = "Executions";
    newRow.appendChild(cell);

    cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 7;
    cell.innerHTML = "Response Times (ms)";
    newRow.appendChild(cell);

    cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 1;
    cell.innerHTML = "Throughput";
    newRow.appendChild(cell);

    cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 2;
    cell.innerHTML = "Network (KB/sec)";
    newRow.appendChild(cell);
}

/*
 * Populates the table identified by id parameter with the specified data and
 * format
 *
 */
function createTable(table, info, formatter, defaultSorts, seriesIndex, headerCreator) {
    var tableRef = table[0];

    // Create header and populate it with data.titles array
    var header = tableRef.createTHead();

    // Call callback is available
    if(headerCreator) {
        headerCreator(header);
    }

    var newRow = header.insertRow(-1);
    for (var index = 0; index < info.titles.length; index++) {
        var cell = document.createElement('th');
        cell.innerHTML = info.titles[index];
        newRow.appendChild(cell);
    }

    var tBody;

    // Create overall body if defined
    if(info.overall){
        tBody = document.createElement('tbody');
        tBody.className = "tablesorter-no-sort";
        tableRef.appendChild(tBody);
        var newRow = tBody.insertRow(-1);
        var data = info.overall.data;
        for(var index=0;index < data.length; index++){
            var cell = newRow.insertCell(-1);
            cell.innerHTML = formatter ? formatter(index, data[index]): data[index];
        }
    }

    // Create regular body
    tBody = document.createElement('tbody');
    tableRef.appendChild(tBody);

    var regexp;
    if(seriesFilter) {
        regexp = new RegExp(seriesFilter, 'i');
    }
    // Populate body with data.items array
    for(var index=0; index < info.items.length; index++){
        var item = info.items[index];
        if((!regexp || filtersOnlySampleSeries && !info.supportsControllersDiscrimination || regexp.test(item.data[seriesIndex]))
                &&
                (!showControllersOnly || !info.supportsControllersDiscrimination || item.isController)){
            if(item.data.length > 0) {
                var newRow = tBody.insertRow(-1);
                for(var col=0; col < item.data.length; col++){
                    var cell = newRow.insertCell(-1);
                    cell.innerHTML = formatter ? formatter(col, item.data[col]) : item.data[col];
                }
            }
        }
    }

    // Add support of columns sort
    table.tablesorter({sortList : defaultSorts});
}

$(document).ready(function() {

    // Customize table sorter default options
    $.extend( $.tablesorter.defaults, {
        theme: 'blue',
        cssInfoBlock: "tablesorter-no-sort",
        widthFixed: true,
        widgets: ['zebra']
    });

    var data = {"OkPercent": 100.0, "KoPercent": 0.0};
    var dataset = [
        {
            "label" : "FAIL",
            "data" : data.KoPercent,
            "color" : "#FF6347"
        },
        {
            "label" : "PASS",
            "data" : data.OkPercent,
            "color" : "#9ACD32"
        }];
    $.plot($("#flot-requests-summary"), dataset, {
        series : {
            pie : {
                show : true,
                radius : 1,
                label : {
                    show : true,
                    radius : 3 / 4,
                    formatter : function(label, series) {
                        return '<div style="font-size:8pt;text-align:center;padding:2px;color:white;">'
                            + label
                            + '<br/>'
                            + Math.round10(series.percent, -2)
                            + '%</div>';
                    },
                    background : {
                        opacity : 0.5,
                        color : '#000'
                    }
                }
            }
        },
        legend : {
            show : true
        }
    });

    // Creates APDEX table
    createTable($("#apdexTable"), {"supportsControllersDiscrimination": true, "overall": {"data": [0.6614285714285715, 500, 1500, "Total"], "isController": false}, "titles": ["Apdex", "T (Toleration threshold)", "F (Frustration threshold)", "Label"], "items": [{"data": [0.45, 500, 1500, "[Normal-20] POST /login-0"], "isController": false}, {"data": [0.51, 500, 1500, "[Normal-20] GET /arsip-bast"], "isController": false}, {"data": [1.0, 500, 1500, "[Normal-20] POST /login-2"], "isController": false}, {"data": [0.975, 500, 1500, "[Normal-20] POST /login-1"], "isController": false}, {"data": [0.985, 500, 1500, "[Normal-20] GET /penghapusan"], "isController": false}, {"data": [0.06, 500, 1500, "[Stress-50] POST /login"], "isController": false}, {"data": [1.0, 500, 1500, "[Normal-20] GET /login"], "isController": false}, {"data": [0.925, 500, 1500, "[Normal-20] GET /dashboard"], "isController": false}, {"data": [0.524, 500, 1500, "[Stress-50] GET /dashboard"], "isController": false}, {"data": [0.14, 500, 1500, "[Stress-50] POST /login-0"], "isController": false}, {"data": [0.642, 500, 1500, "[Stress-50] GET /aset-qr/{kodeAset}"], "isController": false}, {"data": [0.65, 500, 1500, "[Stress-50] POST /login-2"], "isController": false}, {"data": [0.87, 500, 1500, "[Stress-50] POST /login-1"], "isController": false}, {"data": [1.0, 500, 1500, "[Normal-20] GET /master-aset"], "isController": false}, {"data": [1.0, 500, 1500, "[Normal-20] GET /aset-qr/{kodeAset}"], "isController": false}, {"data": [0.3, 500, 1500, "[Normal-20] POST /login"], "isController": false}, {"data": [0.136, 500, 1500, "[Stress-50] GET /arsip-bast"], "isController": false}, {"data": [0.49, 500, 1500, "[Stress-50] GET /login"], "isController": false}, {"data": [0.62, 500, 1500, "[Stress-50] GET /master-aset"], "isController": false}, {"data": [0.582, 500, 1500, "[Stress-50] GET /penghapusan"], "isController": false}, {"data": [0.908, 500, 1500, "[Stress-50] GET /dashboard-0"], "isController": false}, {"data": [0.688, 500, 1500, "[Stress-50] GET /dashboard-1"], "isController": false}, {"data": [1.0, 500, 1500, "[Normal-20] GET /dashboard-1"], "isController": false}, {"data": [1.0, 500, 1500, "[Normal-20] GET /dashboard-0"], "isController": false}]}, function(index, item){
        switch(index){
            case 0:
                item = item.toFixed(3);
                break;
            case 1:
            case 2:
                item = formatDuration(item);
                break;
        }
        return item;
    }, [[0, 0]], 3);

    // Create statistics table
    createTable($("#statisticsTable"), {"supportsControllersDiscrimination": true, "overall": {"data": ["Total", 2800, 0, 0.0, 833.1635714285715, 58, 10089, 590.5, 1701.8000000000002, 2351.95, 5293.689999999993, 46.02991944764097, 2011.136633342923, 50.63515894706559], "isController": false}, "titles": ["Label", "#Samples", "FAIL", "Error %", "Average", "Min", "Max", "Median", "90th pct", "95th pct", "99th pct", "Transactions/s", "Received", "Sent"], "items": [{"data": ["[Normal-20] POST /login-0", 20, 0, 0.0, 1078.1499999999999, 727, 1675, 1096.5, 1625.9000000000005, 1673.8, 1675.0, 3.2185387833923396, 5.148404811715481, 4.4663511828130025], "isController": false}, {"data": ["[Normal-20] GET /arsip-bast", 100, 0, 0.0, 935.3999999999997, 440, 1204, 989.5, 1144.4, 1169.8, 1203.97, 6.690753378830457, 609.8125125451626, 6.004689799946474], "isController": false}, {"data": ["[Normal-20] POST /login-2", 20, 0, 0.0, 194.20000000000002, 130, 350, 179.5, 308.6000000000001, 348.15, 350.0, 3.7334328915437744, 159.64436134963597, 4.76523123949972], "isController": false}, {"data": ["[Normal-20] POST /login-1", 20, 0, 0.0, 179.80000000000004, 84, 612, 162.0, 223.70000000000002, 592.5999999999997, 612.0, 3.854307188282906, 6.1465660531894395, 4.923275197533243], "isController": false}, {"data": ["[Normal-20] GET /penghapusan", 100, 0, 0.0, 350.4599999999999, 181, 599, 334.0, 478.9, 494.95, 598.2899999999996, 6.783800284919612, 366.762452513398, 6.094820568482464], "isController": false}, {"data": ["[Stress-50] POST /login", 50, 0, 0.0, 4030.56, 892, 10089, 3528.5, 7766.2, 8369.849999999999, 10089.0, 1.982710762154017, 91.11562797406614, 7.814668589896106], "isController": false}, {"data": ["[Normal-20] GET /login", 20, 0, 0.0, 172.95, 58, 410, 154.0, 327.0, 405.9, 410.0, 4.188481675392671, 154.1475785340314, 0.7812499999999999], "isController": false}, {"data": ["[Normal-20] GET /dashboard", 100, 0, 0.0, 384.6500000000001, 194, 631, 374.5, 548.2, 582.8499999999997, 630.9399999999999, 6.71366230278617, 297.6171743873783, 12.030830396106076], "isController": false}, {"data": ["[Stress-50] GET /dashboard", 250, 0, 0.0, 966.932, 216, 3768, 954.0, 1496.2, 1666.0, 2874.4900000000116, 6.075186508225802, 269.31349253359576, 10.886686760346041], "isController": false}, {"data": ["[Stress-50] POST /login-0", 50, 0, 0.0, 2910.1, 644, 6623, 2616.5, 5753.4, 6212.1, 6623.0, 2.3437866216659637, 3.7491430530164536, 3.2524617083860687], "isController": false}, {"data": ["[Stress-50] GET /aset-qr/{kodeAset}", 250, 0, 0.0, 657.5840000000003, 139, 2994, 643.0, 1043.2, 1168.0, 2187.7500000000136, 6.432026345579912, 271.7154254463826, 5.841586427138005], "isController": false}, {"data": ["[Stress-50] POST /login-2", 50, 0, 0.0, 676.44, 171, 1791, 607.5, 1315.3999999999999, 1594.6999999999994, 1791.0, 2.0408996285562675, 87.27038284725907, 2.604937318870158], "isController": false}, {"data": ["[Stress-50] POST /login-1", 50, 0, 0.0, 442.28, 75, 2592, 352.5, 743.0, 970.4999999999995, 2592.0, 2.1477663230240553, 3.4251000053694156, 2.7434358891752577], "isController": false}, {"data": ["[Normal-20] GET /master-aset", 100, 0, 0.0, 303.5299999999999, 138, 491, 291.5, 397.0, 444.9, 490.76999999999987, 6.739906989283548, 321.3698229089439, 6.055385185684438], "isController": false}, {"data": ["[Normal-20] GET /aset-qr/{kodeAset}", 100, 0, 0.0, 299.46, 136, 499, 289.0, 426.5000000000001, 461.4999999999999, 498.93999999999994, 7.091192738618635, 299.5613432491845, 6.440243405190753], "isController": false}, {"data": ["[Normal-20] POST /login", 20, 0, 0.0, 1454.5500000000002, 943, 2251, 1455.5, 2053.600000000001, 2242.6, 2251.0, 2.945508100147275, 135.36105486008836, 11.609444035346097], "isController": false}, {"data": ["[Stress-50] GET /arsip-bast", 250, 0, 0.0, 1912.2040000000027, 509, 4439, 1879.0, 2731.9, 3050.699999999998, 4316.790000000002, 6.201781151546724, 565.2463231189997, 5.565856326436952], "isController": false}, {"data": ["[Stress-50] GET /login", 50, 0, 0.0, 1749.7799999999997, 72, 6393, 695.5, 5592.1, 5847.599999999999, 6393.0, 3.242962770787391, 119.34989744130237, 0.6048885636917889], "isController": false}, {"data": ["[Stress-50] GET /master-aset", 250, 0, 0.0, 721.692, 181, 2896, 718.0, 1114.7, 1231.9, 2133.7700000000077, 6.121299674346857, 291.87361123013636, 5.499605176171005], "isController": false}, {"data": ["[Stress-50] GET /penghapusan", 250, 0, 0.0, 835.7759999999997, 196, 3260, 797.0, 1290.6000000000001, 1514.5, 2324.5000000000077, 6.170249524890786, 333.59116620801143, 5.5435835575190655], "isController": false}, {"data": ["[Stress-50] GET /dashboard-0", 250, 0, 0.0, 370.428, 70, 1242, 362.5, 582.0, 684.8, 1092.9100000000014, 6.094290868314563, 9.641358600263274, 5.463436540149188], "isController": false}, {"data": ["[Stress-50] GET /dashboard-1", 250, 0, 0.0, 595.7520000000001, 127, 2940, 575.0, 911.4000000000001, 1078.0499999999993, 2277.1900000000087, 6.090282345489537, 260.3476751869717, 5.453895420716704], "isController": false}, {"data": ["[Normal-20] GET /dashboard-1", 100, 0, 0.0, 243.2, 115, 417, 233.0, 351.0, 392.84999999999997, 416.8599999999999, 6.74854906195168, 288.48729163854773, 6.0433784080172765], "isController": false}, {"data": ["[Normal-20] GET /dashboard-0", 100, 0, 0.0, 140.45, 70, 264, 134.5, 207.0, 224.84999999999997, 263.8499999999999, 6.7663576696664185, 10.70458928208945, 6.0659339265173555], "isController": false}]}, function(index, item){
        switch(index){
            // Errors pct
            case 3:
                item = item.toFixed(2) + '%';
                break;
            // Mean
            case 4:
            // Mean
            case 7:
            // Median
            case 8:
            // Percentile 1
            case 9:
            // Percentile 2
            case 10:
            // Percentile 3
            case 11:
            // Throughput
            case 12:
            // Kbytes/s
            case 13:
            // Sent Kbytes/s
                item = item.toFixed(2);
                break;
        }
        return item;
    }, [[0, 0]], 0, summaryTableHeader);

    // Create error table
    createTable($("#errorsTable"), {"supportsControllersDiscrimination": false, "titles": ["Type of error", "Number of errors", "% in errors", "% in all samples"], "items": []}, function(index, item){
        switch(index){
            case 2:
            case 3:
                item = item.toFixed(2) + '%';
                break;
        }
        return item;
    }, [[1, 1]]);

        // Create top5 errors by sampler
    createTable($("#top5ErrorsBySamplerTable"), {"supportsControllersDiscrimination": false, "overall": {"data": ["Total", 2800, 0, "", "", "", "", "", "", "", "", "", ""], "isController": false}, "titles": ["Sample", "#Samples", "#Errors", "Error", "#Errors", "Error", "#Errors", "Error", "#Errors", "Error", "#Errors", "Error", "#Errors"], "items": [{"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}, {"data": [], "isController": false}]}, function(index, item){
        return item;
    }, [[0, 0]], 0);

});
